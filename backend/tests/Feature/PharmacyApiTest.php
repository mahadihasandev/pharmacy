<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Account;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PharmacyApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_and_blade_entry_set_security_headers(): void
    {
        $this->get('/up')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');

        $this->get('/')
            ->assertOk()
            ->assertSee('Sign In to ERP')
            ->assertHeader('Pragma', 'no-cache');

        $cacheControl = (string) $this->get('/')->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);

        $this->getJson('/session/check')
            ->assertOk()
            ->assertJsonPath('data.authenticated', false);
    }

    public function test_protected_routes_require_session_auth_and_admin_rbac(): void
    {
        $this->getJson('/api/v1/products')->assertUnauthorized();

        $admin = User::factory()->create(['role' => UserRole::Admin, 'designation' => 'Owner']);
        $cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'designation' => 'POS Cashier',
            'permissions' => ['dashboard.view', 'pos.access'],
        ]);

        // Cashier can open dashboard/POS & products, but is forbidden from accounts, accounting, purchases, reports
        $this->actingAs($cashier);

        $this->get('/')->assertOk()->assertSee('7-Day Cashflow Bar Chart');
        $this->get('/accounts')->assertOk()->assertSee('Access Restricted');
        $this->getJson('/api/v1/products')->assertOk();
        $this->getJson('/api/v1/settings/users')->assertForbidden();
        $this->postJson('/api/v1/settings/users', [])->assertForbidden();
        $this->getJson('/api/v1/accounting/coa')->assertForbidden();
        $this->getJson('/api/v1/purchases')->assertForbidden();
        $this->getJson('/api/v1/reports/sales-profit')->assertForbidden();

        // Admin can create & update employees with custom designation and permissions
        $this->flushSession();
        $this->actingAs($admin);
        $created = $this->postJson('/api/v1/settings/users', [
            'name' => 'Tariq Hasan',
            'email' => 'tariq@pharmacy.local',
            'password' => 'Secret1234',
            'role' => 'accountant',
            'designation' => 'Accounts Officer',
            'permissions' => ['dashboard.view', 'accounting.manage', 'reports.view'],
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.designation', 'Accounts Officer')
            ->assertJsonPath('data.permissions.1', 'accounting.manage');

        $empId = $created->json('data.id');
        $this->putJson("/api/v1/settings/users/{$empId}", [
            'designation' => 'Senior Accounts Officer',
            'permissions' => ['dashboard.view', 'accounting.manage'],
        ])->assertOk()
            ->assertJsonPath('data.designation', 'Senior Accounts Officer');
    }

    public function test_pos_sale_stacked_discounts_due_collection_and_return_calculations(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('email', 'pharmacist@pharmacy.local')->firstOrFail();
        $this->actingAs($admin);

        $customer = Party::query()->where('type', 'customer')->where('is_walk_in', false)->firstOrFail();
        $product = Product::query()->where('code', 'NAPA-500')->firstOrFail();
        $initialSmall = $product->stock_small_qty;
        $cashAccount = Account::query()->where('system_key', 'cash')->firstOrFail();

        // 1 Box + 20 Pcs = 120 small units => 1.2 * 250 = 300.00 gross
        // 10% main discount => 30.00 => 270.00, 20 flat special discount => 250.00 grand_total
        // Pay 150 out of 250 => due 100.00
        $saleRes = $this->postJson('/api/v1/sales', [
            'customer_id' => $customer->id,
            'sale_channel' => 'pos',
            'payment_account_id' => $cashAccount->id,
            'discount_type' => 'percent',
            'discount_value' => 10,
            'spl_discount_type' => 'flat',
            'spl_discount_value' => 20,
            'paid_amount' => 150,
            'received_amount' => 200,
            'items' => [
                ['product_id' => $product->id, 'big_qty' => 1, 'small_qty' => 20],
            ],
        ]);

        $saleRes->assertCreated()
            ->assertJsonPath('data.grand_total', 250)
            ->assertJsonPath('data.paid_amount', 150)
            ->assertJsonPath('data.due_amount', 100)
            ->assertJsonPath('data.change_amount', 50);

        $product->refresh();
        $this->assertSame($initialSmall - 120, $product->stock_small_qty);

        // Return 20 Pcs (50.00) against that credit sale -> reduces due from 100 to 50
        $saleId = $saleRes->json('data.id');
        $this->postJson('/api/v1/sale-returns', [
            'sale_id' => $saleId,
            'reason' => 'Excess tablets returned',
            'items' => [
                ['product_id' => $product->id, 'big_qty' => 0, 'small_qty' => 20],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.total_return_amount', 50);

        $product->refresh();
        $this->assertSame($initialSmall - 100, $product->stock_small_qty);

        // Collect 50.00 due
        $this->postJson('/api/v1/party-payments/collection', [
            'party_id' => $customer->id,
            'payment_account_id' => $cashAccount->id,
            'date' => now()->toDateString(),
            'amount' => 50,
            'remarks' => 'Partial settlement',
        ])->assertCreated();

        $tb = $this->getJson('/api/v1/accounting/trial-balance')->assertOk();
        $this->assertEqualsWithDelta($tb->json('data.total_debit'), $tb->json('data.total_credit'), 0.01);

        $bs = $this->getJson('/api/v1/accounting/balance-sheet')->assertOk();
        $this->assertEqualsWithDelta(
            $bs->json('data.total_assets'),
            $bs->json('data.total_liabilities_and_equity'),
            0.01,
        );
    }

    public function test_purchase_stacked_discounts_and_double_entry_voucher_validation(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('email', 'pharmacist@pharmacy.local')->firstOrFail();
        $this->actingAs($admin);

        $supplier = Party::query()->where('type', 'supplier')->firstOrFail();
        $product = Product::query()->where('code', 'ZIM-500')->firstOrFail();
        $cash = Account::query()->where('system_key', 'cash')->firstOrFail();
        $utility = Account::query()->where('system_key', 'utility_expense')->firstOrFail();

        $purRes = $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'purchase_type' => 'supplier_wise',
            'date' => now()->toDateString(),
            'discount_type' => 'percent',
            'discount_value' => 10,
            'paid_amount' => 400,
            'payment_account_id' => $cash->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'big_qty' => 5,
                    'small_qty' => 0,
                    'bonus_big_qty' => 1,
                    'unit_price' => 200,
                ],
            ],
        ]);

        $purRes->assertCreated()
            ->assertJsonPath('data.grand_total', 900)
            ->assertJsonPath('data.paid_amount', 400)
            ->assertJsonPath('data.due_amount', 500);

        $this->postJson('/api/v1/accounting/vouchers', [
            'voucher_type' => 'other_payment',
            'date' => now()->toDateString(),
            'narration' => 'Unbalanced test',
            'entries' => [
                ['account_id' => $utility->id, 'debit' => 500, 'credit' => 0],
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 400],
            ],
        ])->assertUnprocessable();

        $this->postJson('/api/v1/accounting/vouchers', [
            'voucher_type' => 'other_payment',
            'date' => now()->toDateString(),
            'narration' => 'Electricity bill payment',
            'entries' => [
                ['account_id' => $utility->id, 'debit' => 500, 'credit' => 0],
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 500],
            ],
        ])->assertCreated();

        $bs = $this->getJson('/api/v1/accounting/balance-sheet')->assertOk();
        $this->assertEqualsWithDelta(
            $bs->json('data.total_assets'),
            $bs->json('data.total_liabilities_and_equity'),
            0.01,
        );
    }

    public function test_pos_vat_over_return_guard_and_cashier_receipt_lookup(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('email', 'pharmacist@pharmacy.local')->firstOrFail();
        $this->actingAs($admin);

        $customer = Party::query()->where('type', 'customer')->where('is_walk_in', true)->firstOrFail();
        $product = Product::query()->where('code', 'NAPA-500')->firstOrFail();
        $cash = Account::query()->where('system_key', 'cash')->firstOrFail();

        // 1 Box = 250 gross, -10 flat discount = 240 net, +25 VAT = 265 grand total
        $saleRes = $this->postJson('/api/v1/sales', [
            'customer_id' => $customer->id,
            'sale_channel' => 'pos',
            'payment_account_id' => $cash->id,
            'discount_type' => 'flat',
            'discount_value' => 10,
            'total_vat' => 25,
            'paid_amount' => 265,
            'received_amount' => 300,
            'print_without_discount' => true,
            'items' => [
                ['product_id' => $product->id, 'big_qty' => 1, 'small_qty' => 0],
            ],
        ]);

        $saleRes->assertCreated()
            ->assertJsonPath('data.gross_amount', 250)
            ->assertJsonPath('data.discount_amount', 10)
            ->assertJsonPath('data.total_vat', 25)
            ->assertJsonPath('data.grand_total', 265)
            ->assertJsonPath('data.change_amount', 35)
            ->assertJsonPath('data.print_without_discount', true);

        $saleId = $saleRes->json('data.id');
        $invoiceNo = $saleRes->json('data.invoice_no');

        // Trial Balance & Balance Sheet stay balanced with VAT liability posted
        $tb = $this->getJson('/api/v1/accounting/trial-balance')->assertOk();
        $this->assertEqualsWithDelta($tb->json('data.total_debit'), $tb->json('data.total_credit'), 0.01);
        $bs = $this->getJson('/api/v1/accounting/balance-sheet')->assertOk();
        $this->assertEqualsWithDelta($bs->json('data.total_assets'), $bs->json('data.total_liabilities_and_equity'), 0.01);

        // Sales profit report excludes VAT from net_sale
        $report = $this->getJson('/api/v1/reports/sales-profit')->assertOk();
        $row = collect($report->json('data'))->firstWhere('invoice_no', $invoiceNo);
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta(240.0, (float) $row['net_sale'], 0.01);
        $this->assertEqualsWithDelta(25.0, (float) $row['total_vat'], 0.01);

        // Over-return rejected (sold 1 box = 100 pcs, cannot return 2 boxes)
        $this->postJson('/api/v1/sale-returns', [
            'sale_id' => $saleId,
            'reason' => 'Invalid over-return',
            'items' => [
                ['product_id' => $product->id, 'big_qty' => 2, 'small_qty' => 0],
            ],
        ])->assertUnprocessable();

        // Partial return of 50 pcs succeeds, subsequent 60 pcs exceeds remaining 50 pcs -> 422
        $this->postJson('/api/v1/sale-returns', [
            'sale_id' => $saleId,
            'reason' => 'Half box returned',
            'items' => [
                ['product_id' => $product->id, 'big_qty' => 0, 'small_qty' => 50],
            ],
        ])->assertCreated();

        $this->postJson('/api/v1/sale-returns', [
            'sale_id' => $saleId,
            'reason' => 'Excess second return',
            'items' => [
                ['product_id' => $product->id, 'big_qty' => 0, 'small_qty' => 60],
            ],
        ])->assertUnprocessable();

        // Cashier with dashboard.view + pos.access can inspect recent transaction receipt
        $cashier = User::query()->where('email', 'cashier@pharmacy.local')->firstOrFail();
        $this->flushSession();
        $this->actingAs($cashier);
        $this->getJson("/api/v1/sales/by-invoice/{$invoiceNo}")
            ->assertOk()
            ->assertJsonPath('data.total_vat', 25)
            ->assertJsonPath('data.print_without_discount', true);
    }

    public function test_security_hardening_admin_only_registration_deactivation_price_tampering_and_scoped_permissions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('email', 'pharmacist@pharmacy.local')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@pharmacy.local')->firstOrFail();
        $customer = Party::query()->where('type', 'customer')->where('is_walk_in', true)->firstOrFail();
        $supplier = Party::query()->where('type', 'supplier')->firstOrFail();
        $product = Product::query()->where('code', 'NAPA-500')->firstOrFail();
        $cash = Account::query()->where('system_key', 'cash')->firstOrFail();
        $utility = Account::query()->where('system_key', 'utility_expense')->firstOrFail();

        // 1. Public login page does not expose public self-registration
        $this->get('/')->assertOk()->assertDontSee('Create Account');

        // 2. Guest cannot register -> 401; Cashier cannot register -> 403; Admin can register without losing admin session
        $regPayload = [
            'name' => 'New Staff Member',
            'email' => 'newstaff@pharmacy.local',
            'password' => 'SecurePass123',
            'password_confirmation' => 'SecurePass123',
        ];
        $this->postJson('/session/register', $regPayload)->assertUnauthorized();

        $this->flushSession();
        $this->actingAs($cashier)->postJson('/session/register', $regPayload)->assertForbidden();

        $this->flushSession();
        $this->actingAs($admin)->postJson('/session/register', $regPayload)->assertCreated();
        $this->assertSame($admin->id, auth('web')->id());

        // 3. Deactivated user & password-changed user sessions are immediately rejected (401)
        $this->flushSession();
        $this->actingAs($cashier);
        $this->getJson('/api/v1/products')->assertOk();
        $oldCashierHash = $cashier->getAuthPassword();

        $this->flushSession();
        $this->actingAs($admin)->putJson("/api/v1/settings/users/{$cashier->id}", [
            'is_active' => false,
        ])->assertOk();

        // Subsequent request carrying deactivated user's cookie session is immediately unauthorized
        auth('web')->forgetUser();
        $this->flushSession();
        $this->withSession([
            'login_web_'.sha1(\Illuminate\Auth\SessionGuard::class) => $cashier->id,
            'password_hash_web' => $oldCashierHash,
        ])->getJson('/api/v1/products')->assertUnauthorized();

        // Re-activate cashier and rotate password -> stale cookie holding old password hash is rejected
        $this->flushSession();
        $this->actingAs($admin)->putJson("/api/v1/settings/users/{$cashier->id}", [
            'is_active' => true,
            'password' => 'RotatedPass99!',
        ])->assertOk();

        auth('web')->forgetUser();
        $this->flushSession();
        $this->withSession([
            'login_web_'.sha1(\Illuminate\Auth\SessionGuard::class) => $cashier->id,
            'password_hash_web' => $oldCashierHash,
        ])->getJson('/api/v1/products')->assertUnauthorized();

        // 4. Client-supplied sale unit_mrp & return unit_price cannot tamper with pricing or refunds
        $this->flushSession();
        $this->actingAs($admin);
        $tamperedSale = $this->postJson('/api/v1/sales', [
            'customer_id' => $customer->id,
            'sale_channel' => 'pos',
            'payment_account_id' => $cash->id,
            'paid_amount' => 250,
            'items' => [
                ['product_id' => $product->id, 'big_qty' => 1, 'small_qty' => 0, 'unit_mrp' => 0.01],
            ],
        ])->assertCreated();

        $tamperedSale->assertJsonPath('data.gross_amount', 250)
            ->assertJsonPath('data.grand_total', 250);

        $tamperedReturn = $this->postJson('/api/v1/sale-returns', [
            'sale_id' => $tamperedSale->json('data.id'),
            'reason' => 'Tamper test',
            'items' => [
                ['product_id' => $product->id, 'big_qty' => 1, 'small_qty' => 0, 'unit_price' => 99999],
            ],
        ])->assertCreated();

        $tamperedReturn->assertJsonPath('data.total_return_amount', 250);

        // 5. Non-payment COA account & party-type mismatches are rejected (422)
        $this->postJson('/api/v1/sales', [
            'customer_id' => $customer->id,
            'payment_account_id' => $utility->id,
            'paid_amount' => 250,
            'items' => [['product_id' => $product->id, 'big_qty' => 1, 'small_qty' => 0]],
        ])->assertUnprocessable();

        $this->postJson('/api/v1/party-payments/supplier_payment', [
            'party_id' => $customer->id,
            'payment_account_id' => $cash->id,
            'date' => now()->toDateString(),
            'amount' => 100,
        ])->assertUnprocessable();

        // 6. Scoped permissions for POS Cashier: cannot create supplier, opening balance, or non-instant purchase
        $cashier->refresh();
        $this->flushSession();
        $this->actingAs($cashier);
        $this->postJson('/api/v1/parties', [
            'type' => 'supplier',
            'name' => 'Rogue Supplier',
        ])->assertForbidden();

        $this->postJson('/api/v1/parties', [
            'type' => 'customer',
            'name' => 'Opening Balance Customer',
            'opening_balance' => 5000,
        ])->assertForbidden();

        $this->postJson('/api/v1/parties', [
            'type' => 'customer',
            'name' => 'Quick POS Customer',
        ])->assertCreated();

        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'purchase_type' => 'supplier_wise',
            'date' => now()->toDateString(),
            'paid_amount' => 100,
            'payment_account_id' => $cash->id,
            'items' => [['product_id' => $product->id, 'big_qty' => 1, 'unit_price' => 100]],
        ])->assertForbidden();

        // 7. Sales-only user cannot post or view supplier payments
        $salesStaff = User::factory()->create([
            'role' => UserRole::Pharmacist,
            'designation' => 'Sales Desk',
            'permissions' => ['dashboard.view', 'sales.manage'],
            'is_active' => true,
        ]);
        $this->flushSession();
        $this->actingAs($salesStaff);
        $this->postJson('/api/v1/party-payments/supplier_payment', [
            'party_id' => $supplier->id,
            'payment_account_id' => $cash->id,
            'date' => now()->toDateString(),
            'amount' => 100,
        ])->assertForbidden();
        $this->getJson('/api/v1/party-payments?direction=supplier_payment')->assertForbidden();
    }
}
