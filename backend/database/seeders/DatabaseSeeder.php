<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\BalanceType;
use App\Enums\MovementType;
use App\Enums\PartyType;
use App\Enums\UserRole;
use App\Enums\VoucherType;
use App\Models\Account;
use App\Models\AccountControl;
use App\Models\AccountGroup;
use App\Models\AccountSubsidiary;
use App\Models\Category;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductType;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\SaleService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Company::query()->updateOrCreate(
            ['code' => '001'],
            [
                'name' => 'Infinite Pharma',
                'business_type' => 'Pharmacy',
                'short_name' => 'Infinite Pharma',
                'phone' => '+880 1711-000111',
                'email' => 'pharmacy@infinitepharma.local',
                'address' => 'Plot 14, Road 7, Dhanmondi, Dhaka 1205',
                'vat_no' => 'VAT-902114',
                'bin_no' => '003489120-0201',
                'tin_no' => '4589120341',
                'currency_symbol' => '৳',
                'sale_note' => 'Goods once sold are accepted for return within 7 days with original invoice.',
            ],
        );

        $admin = User::query()->updateOrCreate(
            ['email' => 'pharmacist@pharmacy.local'],
            [
                'name' => 'Dr. Elena Vance',
                'password' => 'Password123!',
                'role' => UserRole::Admin,
                'designation' => 'Owner / Managing Director',
                'permissions' => \App\Support\Permissions::allKeys(),
                'is_active' => true,
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'cashier@pharmacy.local'],
            [
                'name' => 'Nadia Karim',
                'password' => 'Password123!',
                'role' => UserRole::Cashier,
                'designation' => 'POS Cashier',
                'permissions' => ['dashboard.view', 'pos.access'],
                'is_active' => true,
            ],
        );

        foreach ([
            [
                'email' => 'chief.pharmacist@pharmacy.local',
                'name' => 'Dr. Mahmudul Hasan',
                'role' => UserRole::Pharmacist,
                'designation' => 'Chief Pharmacist',
                'permissions' => ['dashboard.view', 'pos.access', 'sales.manage', 'purchases.manage', 'products.manage', 'inventory.manage'],
            ],
            [
                'email' => 'staff.pharmacist@pharmacy.local',
                'name' => 'Tasnima Akter',
                'role' => UserRole::Pharmacist,
                'designation' => 'Staff Pharmacist',
                'permissions' => ['dashboard.view', 'pos.access', 'sales.manage', 'products.manage', 'inventory.manage'],
            ],
            [
                'email' => 'accounts@pharmacy.local',
                'name' => 'Rafiqul Islam',
                'role' => UserRole::Accountant,
                'designation' => 'Accounts Officer',
                'permissions' => ['dashboard.view', 'accounting.manage', 'parties.manage', 'reports.view'],
            ],
            [
                'email' => 'store@pharmacy.local',
                'name' => 'Kamrul Chowdhury',
                'role' => UserRole::Pharmacist,
                'designation' => 'Store Manager',
                'permissions' => ['dashboard.view', 'purchases.manage', 'products.manage', 'inventory.manage', 'parties.manage'],
            ],
            [
                'email' => 'billing@pharmacy.local',
                'name' => 'Sadia Afrin',
                'role' => UserRole::Cashier,
                'designation' => 'POS Cashier',
                'permissions' => ['dashboard.view', 'pos.access', 'sales.manage'],
            ],
        ] as $empDef) {
            User::query()->updateOrCreate(
                ['email' => $empDef['email']],
                [
                    'name' => $empDef['name'],
                    'password' => 'Password123!',
                    'role' => $empDef['role'],
                    'designation' => $empDef['designation'],
                    'permissions' => $empDef['permissions'],
                    'is_active' => true,
                ],
            );
        }

        // 1. Seed 4-Tier Chart of Accounts
        $coaStructure = [
            ['group' => 'Asset', 'type' => BalanceType::Debit, 'controls' => [
                'Current Asset' => [
                    'Cash In Hand' => [
                        ['code' => '1001', 'name' => 'Cash', 'key' => 'cash', 'pay' => true, 'open' => 150000],
                        ['code' => '1002', 'name' => 'Petty Cash', 'key' => 'petty_cash', 'pay' => true, 'open' => 25000],
                    ],
                    'Cash in Bank' => [
                        ['code' => '1003', 'name' => 'Bank Account (DBBL)', 'key' => 'bank', 'pay' => true, 'open' => 350000],
                    ],
                    'Stock' => [
                        ['code' => '1010', 'name' => 'Current Stock', 'key' => 'inventory', 'pay' => false, 'open' => 0],
                    ],
                    'Trading Acc Receivables' => [
                        ['code' => '1020', 'name' => 'A/C Receivables Customers', 'key' => 'receivables', 'pay' => false, 'open' => 0],
                    ],
                ],
                'Fixed Asset' => [
                    'Equipment & Fixtures' => [
                        ['code' => '1101', 'name' => 'Pharmacy Dispensing Fixtures', 'key' => null, 'pay' => false, 'open' => 220000],
                    ],
                ],
            ]],
            ['group' => 'Liabilities', 'type' => BalanceType::Credit, 'controls' => [
                'Short Term Liabilities' => [
                    'Trading Acc Payable' => [
                        ['code' => '2001', 'name' => 'Accounts Payable Suppliers', 'key' => 'payables', 'pay' => false, 'open' => 0],
                    ],
                ],
                'Long Term Liabilities' => [
                    'Loans' => [
                        ['code' => '2101', 'name' => 'Business Term Loan', 'key' => null, 'pay' => false, 'open' => 0],
                    ],
                ],
            ]],
            ['group' => 'Owners Equity', 'type' => BalanceType::Credit, 'controls' => [
                'Capital' => [
                    'Owners Capital' => [
                        ['code' => '3001', 'name' => 'Paid-Up Capital', 'key' => 'capital', 'pay' => false, 'open' => 745000],
                    ],
                ],
            ]],
            ['group' => 'Revenue', 'type' => BalanceType::Credit, 'controls' => [
                'Sales' => [
                    'Sales Revenue' => [
                        ['code' => '4001', 'name' => 'Sales', 'key' => 'sales', 'pay' => false, 'open' => 0],
                    ],
                ],
                'Vat Tax Revenue' => [
                    'VAT Revenue' => [
                        ['code' => '4010', 'name' => 'VAT Revenue', 'key' => 'vat_revenue', 'pay' => false, 'open' => 0],
                    ],
                ],
                'Other Revenue' => [
                    'Service Revenue' => [
                        ['code' => '4020', 'name' => 'Consultation & Service Revenue', 'key' => 'service_revenue', 'pay' => false, 'open' => 0],
                    ],
                ],
            ]],
            ['group' => 'Purchase', 'type' => BalanceType::Debit, 'controls' => [
                'Purchase' => [
                    'Purchase' => [
                        ['code' => '5001', 'name' => 'Purchase', 'key' => 'purchase', 'pay' => false, 'open' => 0],
                    ],
                ],
            ]],
            ['group' => 'Sales Return', 'type' => BalanceType::Debit, 'controls' => [
                'Sales Return' => [
                    'Sales Return' => [
                        ['code' => '4090', 'name' => 'Sales Return', 'key' => 'sales_return', 'pay' => false, 'open' => 0],
                    ],
                ],
            ]],
            ['group' => 'Purchase Return', 'type' => BalanceType::Credit, 'controls' => [
                'Purchase Return' => [
                    'Purchase Return' => [
                        ['code' => '5090', 'name' => 'Purchase Return', 'key' => 'purchase_return', 'pay' => false, 'open' => 0],
                    ],
                ],
            ]],
            ['group' => 'Expenses', 'type' => BalanceType::Debit, 'controls' => [
                'Salary Expenses' => [
                    'Staff Salaries' => [
                        ['code' => '6001', 'name' => 'Staff Salary', 'key' => 'salary_expense', 'pay' => false, 'open' => 0],
                    ],
                ],
                'House Rent' => [
                    'Pharmacy Rent' => [
                        ['code' => '6002', 'name' => 'Pharmacy & Clinic Rent', 'key' => 'rent_expense', 'pay' => false, 'open' => 0],
                    ],
                ],
                'Utility Expenses' => [
                    'Electricity & Internet' => [
                        ['code' => '6003', 'name' => 'Utility Bills', 'key' => 'utility_expense', 'pay' => false, 'open' => 0],
                    ],
                ],
                'Interest Expenses' => [
                    'Bank Charges' => [
                        ['code' => '6010', 'name' => 'Bank Interest & Fees', 'key' => 'bank_interest', 'pay' => false, 'open' => 0],
                    ],
                ],
            ]],
            ['group' => 'Depreciation', 'type' => BalanceType::Debit, 'controls' => [
                'Depreciation Expense' => [
                    'Fixture Depreciation' => [
                        ['code' => '6090', 'name' => 'Depreciation Expense', 'key' => null, 'pay' => false, 'open' => 0],
                    ],
                ],
            ]],
            ['group' => 'Accumulated Depreciation', 'type' => BalanceType::Credit, 'controls' => [
                'Accumulated Depreciation' => [
                    'Fixture Accum. Depr.' => [
                        ['code' => '1190', 'name' => 'Accumulated Depreciation', 'key' => null, 'pay' => false, 'open' => 0],
                    ],
                ],
            ]],
        ];

        $arSubId = null;
        $apSubId = null;

        foreach ($coaStructure as $gDef) {
            $group = AccountGroup::query()->updateOrCreate(
                ['name' => $gDef['group']],
                ['balance_type' => $gDef['type']],
            );

            foreach ($gDef['controls'] as $controlName => $subsidiaries) {
                $control = AccountControl::query()->updateOrCreate(
                    ['account_group_id' => $group->id, 'name' => $controlName],
                );

                foreach ($subsidiaries as $subName => $accounts) {
                    $sub = AccountSubsidiary::query()->updateOrCreate(
                        ['account_control_id' => $control->id, 'name' => $subName],
                    );

                    if ($subName === 'Trading Acc Receivables') {
                        $arSubId = $sub->id;
                    }
                    if ($subName === 'Trading Acc Payable') {
                        $apSubId = $sub->id;
                    }

                    foreach ($accounts as $acc) {
                        Account::query()->updateOrCreate(
                            ['code' => $acc['code']],
                            [
                                'account_subsidiary_id' => $sub->id,
                                'name' => $acc['name'],
                                'system_key' => $acc['key'],
                                'opening_balance' => $acc['open'],
                                'is_payment_account' => $acc['pay'],
                                'is_system' => true,
                                'is_active' => true,
                            ],
                        );
                    }
                }
            }
        }

        // 2. Catalog Dictionaries
        $seedDict = function (string $model, array $names): array {
            $ids = [];
            foreach ($names as $name) {
                $record = $model::query()->updateOrCreate(
                    ['slug' => Str::slug($name) ?: strtolower($name)],
                    ['name' => $name],
                );
                $ids[$name] = $record->id;
            }

            return $ids;
        };

        $categories = $seedDict(Category::class, ['Fertility Care', 'Antibiotics', 'Analgesics', 'Cardiovascular', 'Endocrinology', 'Supplements', 'Gastroenterology', 'Respiratory']);
        $units = $seedDict(Unit::class, ['Box', 'Strip', 'Pcs', 'Bottle', 'Vial', 'Tube', 'Sachet']);
        $types = $seedDict(ProductType::class, ['Tab.', 'Cap.', 'Inj.', 'Syrup', 'Gel', 'Kit', 'Drop', 'Inhaler']);
        $generics = $seedDict(Generic::class, [
            'Paracetamol', 'Amoxicillin', 'Azithromycin', 'Metformin', 'Atorvastatin',
            'Progesterone', 'Folic Acid', 'Salbutamol', 'Omeprazole', 'Esomeprazole',
            'Cefixime', 'Ciprofloxacin', 'Losartan', 'Amlodipine', 'Cetirizine',
            'Montelukast', 'Vitamin D3', 'Calcium + Vit D', 'Clomiphene', 'Letrozole',
            'Doxycycline', 'Pantoprazole', 'Insulin Glargine', 'Zinc Sulfate',
        ]);

        // 3. Parties (Customers & Suppliers)
        $walkIn = Party::query()->updateOrCreate(
            ['name' => 'Cash Customer', 'type' => PartyType::Customer],
            [
                'company_id' => 1,
                'short_name' => 'Walk-in',
                'is_walk_in' => true,
                'opening_balance' => 0,
            ],
        );

        $custAcc1 = Account::query()->updateOrCreate(
            ['code' => 'AR-001'],
            ['account_subsidiary_id' => $arSubId, 'name' => 'Dr. Farhana Yasmin', 'opening_balance' => 0, 'is_system' => false],
        );
        $customer1 = Party::query()->updateOrCreate(
            ['name' => 'Dr. Farhana Yasmin', 'type' => PartyType::Customer],
            [
                'company_id' => 1,
                'account_id' => $custAcc1->id,
                'short_name' => 'Farhana',
                'mobile' => '01712345678',
                'address' => 'Banani, Dhaka',
                'opening_balance' => 0,
            ],
        );

        foreach ([
            ['code' => 'AR-002', 'name' => 'Dr. Tanvir Ahmed', 'short' => 'Tanvir', 'mobile' => '01711002201', 'address' => 'Gulshan-2, Dhaka'],
            ['code' => 'AR-003', 'name' => 'Nusrat Jahan', 'short' => 'Nusrat', 'mobile' => '01711002202', 'address' => 'Dhanmondi 27, Dhaka'],
            ['code' => 'AR-004', 'name' => 'Imran Hossain', 'short' => 'Imran', 'mobile' => '01711002203', 'address' => 'Uttara Sector 7, Dhaka'],
            ['code' => 'AR-005', 'name' => 'Shabnam Sultana', 'short' => 'Shabnam', 'mobile' => '01711002204', 'address' => 'Bashundhara R/A, Dhaka'],
            ['code' => 'AR-006', 'name' => 'Mahfuzur Rahman', 'short' => 'Mahfuz', 'mobile' => '01711002205', 'address' => 'Mirpur DOHS, Dhaka'],
            ['code' => 'AR-007', 'name' => 'Sabina Yasmin', 'short' => 'Sabina', 'mobile' => '01711002206', 'address' => 'Lalmatia, Dhaka'],
            ['code' => 'AR-008', 'name' => 'Ashraful Alam', 'short' => 'Ashraf', 'mobile' => '01711002207', 'address' => 'Mohakhali DOHS, Dhaka'],
            ['code' => 'AR-009', 'name' => 'Farida Parvin', 'short' => 'Farida', 'mobile' => '01711002208', 'address' => 'Panthapath, Dhaka'],
            ['code' => 'AR-010', 'name' => 'Dr. Rezaul Karim', 'short' => 'Rezaul', 'mobile' => '01811002209', 'address' => 'Green Road, Dhaka'],
            ['code' => 'AR-011', 'name' => 'Lamia Tabassum', 'short' => 'Lamia', 'mobile' => '01811002210', 'address' => 'Banani Road 11, Dhaka'],
            ['code' => 'AR-012', 'name' => 'Saiful Islam', 'short' => 'Saiful', 'mobile' => '01811002211', 'address' => 'Baridhara J Block, Dhaka'],
            ['code' => 'AR-013', 'name' => 'Mehnaz Rahman', 'short' => 'Mehnaz', 'mobile' => '01811002212', 'address' => 'Niketan, Dhaka'],
            ['code' => 'AR-014', 'name' => 'Jahangir Alam', 'short' => 'Jahangir', 'mobile' => '01811002213', 'address' => 'Kalabagan, Dhaka'],
            ['code' => 'AR-015', 'name' => 'Samira Hossain', 'short' => 'Samira', 'mobile' => '01911002214', 'address' => 'Mohammadpur, Dhaka'],
            ['code' => 'AR-016', 'name' => 'Dr. Nafisa Chowdhury', 'short' => 'Nafisa', 'mobile' => '01911002215', 'address' => 'Shantinagar, Dhaka'],
            ['code' => 'AR-017', 'name' => 'Tariqul Islam', 'short' => 'Tariqul', 'mobile' => '01911002216', 'address' => 'Baily Road, Dhaka'],
            ['code' => 'AR-018', 'name' => 'Rubina Akter', 'short' => 'Rubina', 'mobile' => '01911002217', 'address' => 'Eskaton, Dhaka'],
            ['code' => 'AR-019', 'name' => 'Faisal Mahmud', 'short' => 'Faisal', 'mobile' => '01611002218', 'address' => 'Motijheel, Dhaka'],
            ['code' => 'AR-020', 'name' => 'Tanjila Akter', 'short' => 'Tanjila', 'mobile' => '01611002219', 'address' => 'Uttara Sector 11, Dhaka'],
            ['code' => 'AR-021', 'name' => 'Anisur Rahman', 'short' => 'Anisur', 'mobile' => '01611002220', 'address' => 'Zigatola, Dhaka'],
        ] as $custDef) {
            $custAcc = Account::query()->updateOrCreate(
                ['code' => $custDef['code']],
                ['account_subsidiary_id' => $arSubId, 'name' => $custDef['name'], 'opening_balance' => 0, 'is_system' => false],
            );
            Party::query()->updateOrCreate(
                ['name' => $custDef['name'], 'type' => PartyType::Customer],
                [
                    'company_id' => 1,
                    'account_id' => $custAcc->id,
                    'short_name' => $custDef['short'],
                    'mobile' => $custDef['mobile'],
                    'address' => $custDef['address'],
                    'opening_balance' => 0,
                ],
            );
        }

        $supplierMap = [];
        foreach ([
            ['code' => 'AP-001', 'name' => 'Square Pharmaceuticals', 'short' => 'Square', 'mobile' => '01811223344'],
            ['code' => 'AP-002', 'name' => 'Incepta Pharmaceuticals', 'short' => 'Incepta', 'mobile' => '01822334455'],
            ['code' => 'AP-003', 'name' => 'Renata PLC', 'short' => 'Renata', 'mobile' => '01833445566'],
        ] as $supDef) {
            $acc = Account::query()->updateOrCreate(
                ['code' => $supDef['code']],
                ['account_subsidiary_id' => $apSubId, 'name' => $supDef['name'], 'opening_balance' => 0, 'is_system' => false],
            );
            $supplier = Party::query()->updateOrCreate(
                ['name' => $supDef['name'], 'type' => PartyType::Supplier],
                [
                    'company_id' => 1,
                    'account_id' => $acc->id,
                    'short_name' => $supDef['short'],
                    'mobile' => $supDef['mobile'],
                    'opening_balance' => 0,
                ],
            );
            $supplierMap[$supDef['short']] = $supplier->id;
        }

        // 4. Pharmacy Products + Dual-Unit Batches
        if (Product::query()->count() === 0) {
            $productsData = [
                [
                    'supplier' => 'Square', 'category' => 'Analgesics', 'generic' => 'Paracetamol', 'type' => 'Tab.',
                    'big' => 'Box', 'small' => 'Pcs', 'conv' => 100, 'name' => 'Napa Extra 500mg', 'code' => 'NAPA-500',
                    'barcode' => '8901001001', 'rack' => 'A-01', 'cost' => 180, 'mrp' => 250, 'alert' => 5, 'auto' => 15,
                    'big_stock' => 24, 'exp_days' => 400, 'pin' => true,
                ],
                [
                    'supplier' => 'Incepta', 'category' => 'Fertility Care', 'generic' => 'Progesterone', 'type' => 'Inj.',
                    'big' => 'Box', 'small' => 'Vial', 'conv' => 5, 'name' => 'Progestin Depot 250mg', 'code' => 'PROG-250',
                    'barcode' => '8901001002', 'rack' => 'F-02', 'cost' => 1450, 'mrp' => 1850, 'alert' => 4, 'auto' => 10,
                    'big_stock' => 12, 'exp_days' => 25, 'pin' => true,
                ],
                [
                    'supplier' => 'Renata', 'category' => 'Supplements', 'generic' => 'Folic Acid', 'type' => 'Tab.',
                    'big' => 'Box', 'small' => 'Pcs', 'conv' => 30, 'name' => 'Folate Care 5mg', 'code' => 'FOL-005',
                    'barcode' => '8901001003', 'rack' => 'F-01', 'cost' => 95, 'mrp' => 150, 'alert' => 8, 'auto' => 20,
                    'big_stock' => 18, 'exp_days' => 360, 'pin' => true,
                ],
                [
                    'supplier' => 'Square', 'category' => 'Antibiotics', 'generic' => 'Azithromycin', 'type' => 'Tab.',
                    'big' => 'Box', 'small' => 'Pcs', 'conv' => 10, 'name' => 'Zimax 500mg', 'code' => 'ZIM-500',
                    'barcode' => '8901001004', 'rack' => 'B-04', 'cost' => 280, 'mrp' => 360, 'alert' => 6, 'auto' => 12,
                    'big_stock' => 3, 'exp_days' => 280, 'pin' => true,
                ],
                [
                    'supplier' => 'Incepta', 'category' => 'Endocrinology', 'generic' => 'Metformin', 'type' => 'Tab.',
                    'big' => 'Box', 'small' => 'Pcs', 'conv' => 30, 'name' => 'Comet XR 500mg', 'code' => 'COM-500',
                    'barcode' => '8901001005', 'rack' => 'C-02', 'cost' => 160, 'mrp' => 225, 'alert' => 10, 'auto' => 25,
                    'big_stock' => 15, 'exp_days' => 310, 'pin' => true,
                ],
                [
                    'supplier' => 'Renata', 'category' => 'Cardiovascular', 'generic' => 'Atorvastatin', 'type' => 'Tab.',
                    'big' => 'Box', 'small' => 'Pcs', 'conv' => 30, 'name' => 'Atova 20mg', 'code' => 'ATV-020',
                    'barcode' => '8901001006', 'rack' => 'C-08', 'cost' => 420, 'mrp' => 540, 'alert' => 5, 'auto' => 15,
                    'big_stock' => 9, 'exp_days' => 210, 'pin' => false,
                ],
                [
                    'supplier' => 'Square', 'category' => 'Antibiotics', 'generic' => 'Amoxicillin', 'type' => 'Cap.',
                    'big' => 'Box', 'small' => 'Pcs', 'conv' => 50, 'name' => 'Moxacil 500mg', 'code' => 'MOX-500',
                    'barcode' => '8901001007', 'rack' => 'B-01', 'cost' => 310, 'mrp' => 400, 'alert' => 6, 'auto' => 12,
                    'big_stock' => 14, 'exp_days' => 45, 'pin' => true,
                ],
                [
                    'supplier' => 'Incepta', 'category' => 'Respiratory', 'generic' => 'Salbutamol', 'type' => 'Syrup',
                    'big' => 'Box', 'small' => 'Bottle', 'conv' => 1, 'name' => 'Ventolin Resp. 100ml', 'code' => 'VEN-100',
                    'barcode' => '8901001008', 'rack' => 'D-03', 'cost' => 110, 'mrp' => 155, 'alert' => 5, 'auto' => 10,
                    'big_stock' => 11, 'exp_days' => 190, 'pin' => false,
                ],
                // 30 additional realistic pharmacy products
                ['supplier' => 'Square', 'category' => 'Gastroenterology', 'generic' => 'Omeprazole', 'type' => 'Cap.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 60, 'name' => 'Seclo 20mg', 'code' => 'SEC-020', 'barcode' => '8901001009', 'rack' => 'G-01', 'cost' => 240, 'mrp' => 330, 'alert' => 8, 'auto' => 20, 'big_stock' => 22, 'exp_days' => 380, 'pin' => true],
                ['supplier' => 'Incepta', 'category' => 'Gastroenterology', 'generic' => 'Esomeprazole', 'type' => 'Cap.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 50, 'name' => 'Sergel 20mg', 'code' => 'SER-020', 'barcode' => '8901001010', 'rack' => 'G-02', 'cost' => 260, 'mrp' => 350, 'alert' => 8, 'auto' => 20, 'big_stock' => 28, 'exp_days' => 350, 'pin' => true],
                ['supplier' => 'Square', 'category' => 'Gastroenterology', 'generic' => 'Pantoprazole', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 30, 'name' => 'Pantonix 40mg', 'code' => 'PAN-040', 'barcode' => '8901001011', 'rack' => 'G-03', 'cost' => 190, 'mrp' => 270, 'alert' => 6, 'auto' => 15, 'big_stock' => 16, 'exp_days' => 320, 'pin' => false],
                ['supplier' => 'Renata', 'category' => 'Antibiotics', 'generic' => 'Cefixime', 'type' => 'Cap.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 14, 'name' => 'Cef-3 200mg', 'code' => 'CEF-200', 'barcode' => '8901001012', 'rack' => 'B-05', 'cost' => 360, 'mrp' => 490, 'alert' => 5, 'auto' => 12, 'big_stock' => 10, 'exp_days' => 270, 'pin' => true],
                ['supplier' => 'Square', 'category' => 'Antibiotics', 'generic' => 'Ciprofloxacin', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 20, 'name' => 'Ciprocin 500mg', 'code' => 'CIP-500', 'barcode' => '8901001013', 'rack' => 'B-06', 'cost' => 220, 'mrp' => 300, 'alert' => 6, 'auto' => 15, 'big_stock' => 14, 'exp_days' => 295, 'pin' => false],
                ['supplier' => 'Incepta', 'category' => 'Antibiotics', 'generic' => 'Doxycycline', 'type' => 'Cap.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 50, 'name' => 'Doxycap 100mg', 'code' => 'DOX-100', 'barcode' => '8901001014', 'rack' => 'B-07', 'cost' => 140, 'mrp' => 200, 'alert' => 5, 'auto' => 12, 'big_stock' => 4, 'exp_days' => 240, 'pin' => false],
                ['supplier' => 'Renata', 'category' => 'Cardiovascular', 'generic' => 'Losartan', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 30, 'name' => 'Osartan 50mg', 'code' => 'OSR-050', 'barcode' => '8901001015', 'rack' => 'C-04', 'cost' => 210, 'mrp' => 285, 'alert' => 6, 'auto' => 15, 'big_stock' => 19, 'exp_days' => 340, 'pin' => false],
                ['supplier' => 'Square', 'category' => 'Cardiovascular', 'generic' => 'Amlodipine', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 50, 'name' => 'Camlo 5mg', 'code' => 'CAM-005', 'barcode' => '8901001016', 'rack' => 'C-05', 'cost' => 175, 'mrp' => 240, 'alert' => 6, 'auto' => 15, 'big_stock' => 17, 'exp_days' => 365, 'pin' => false],
                ['supplier' => 'Incepta', 'category' => 'Respiratory', 'generic' => 'Cetirizine', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 50, 'name' => 'Alatrol 10mg', 'code' => 'ALA-010', 'barcode' => '8901001017', 'rack' => 'D-01', 'cost' => 115, 'mrp' => 165, 'alert' => 10, 'auto' => 25, 'big_stock' => 26, 'exp_days' => 420, 'pin' => true],
                ['supplier' => 'Square', 'category' => 'Respiratory', 'generic' => 'Montelukast', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 30, 'name' => 'Monas 10mg', 'code' => 'MON-010', 'barcode' => '8901001018', 'rack' => 'D-02', 'cost' => 360, 'mrp' => 480, 'alert' => 6, 'auto' => 15, 'big_stock' => 14, 'exp_days' => 300, 'pin' => true],
                ['supplier' => 'Renata', 'category' => 'Supplements', 'generic' => 'Vitamin D3', 'type' => 'Cap.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 10, 'name' => 'D-Rise 20000IU', 'code' => 'DRS-20K', 'barcode' => '8901001019', 'rack' => 'S-01', 'cost' => 250, 'mrp' => 340, 'alert' => 5, 'auto' => 15, 'big_stock' => 13, 'exp_days' => 390, 'pin' => false],
                ['supplier' => 'Square', 'category' => 'Supplements', 'generic' => 'Calcium + Vit D', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 30, 'name' => 'Calbo-D 500mg', 'code' => 'CBD-500', 'barcode' => '8901001020', 'rack' => 'S-02', 'cost' => 210, 'mrp' => 285, 'alert' => 8, 'auto' => 20, 'big_stock' => 21, 'exp_days' => 410, 'pin' => false],
                ['supplier' => 'Incepta', 'category' => 'Fertility Care', 'generic' => 'Clomiphene', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 10, 'name' => 'Clomid Forte 50mg', 'code' => 'CLM-050', 'barcode' => '8901001021', 'rack' => 'F-03', 'cost' => 310, 'mrp' => 420, 'alert' => 4, 'auto' => 10, 'big_stock' => 9, 'exp_days' => 250, 'pin' => false],
                ['supplier' => 'Renata', 'category' => 'Fertility Care', 'generic' => 'Letrozole', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 10, 'name' => 'Letrol 2.5mg', 'code' => 'LET-025', 'barcode' => '8901001022', 'rack' => 'F-04', 'cost' => 390, 'mrp' => 520, 'alert' => 4, 'auto' => 10, 'big_stock' => 8, 'exp_days' => 275, 'pin' => false],
                ['supplier' => 'Incepta', 'category' => 'Fertility Care', 'generic' => 'Progesterone', 'type' => 'Gel', 'big' => 'Box', 'small' => 'Tube', 'conv' => 1, 'name' => 'Endometrin Vaginal Gel', 'code' => 'END-GEL', 'barcode' => '8901001023', 'rack' => 'F-05', 'cost' => 680, 'mrp' => 880, 'alert' => 4, 'auto' => 8, 'big_stock' => 7, 'exp_days' => 40, 'pin' => false],
                ['supplier' => 'Square', 'category' => 'Endocrinology', 'generic' => 'Insulin Glargine', 'type' => 'Inj.', 'big' => 'Box', 'small' => 'Vial', 'conv' => 1, 'name' => 'Lantus SoloStar 100IU', 'code' => 'LAN-100', 'barcode' => '8901001024', 'rack' => 'E-01', 'cost' => 1050, 'mrp' => 1350, 'alert' => 3, 'auto' => 8, 'big_stock' => 6, 'exp_days' => 180, 'pin' => false],
                ['supplier' => 'Renata', 'category' => 'Supplements', 'generic' => 'Zinc Sulfate', 'type' => 'Syrup', 'big' => 'Box', 'small' => 'Bottle', 'conv' => 1, 'name' => 'Zinca Syrup 100ml', 'code' => 'ZNC-100', 'barcode' => '8901001025', 'rack' => 'S-03', 'cost' => 65, 'mrp' => 95, 'alert' => 6, 'auto' => 15, 'big_stock' => 18, 'exp_days' => 330, 'pin' => false],
                ['supplier' => 'Square', 'category' => 'Analgesics', 'generic' => 'Paracetamol', 'type' => 'Syrup', 'big' => 'Box', 'small' => 'Bottle', 'conv' => 1, 'name' => 'Napa Syrup 60ml', 'code' => 'NAP-SYR', 'barcode' => '8901001026', 'rack' => 'A-02', 'cost' => 32, 'mrp' => 45, 'alert' => 10, 'auto' => 24, 'big_stock' => 30, 'exp_days' => 370, 'pin' => false],
                ['supplier' => 'Incepta', 'category' => 'Analgesics', 'generic' => 'Paracetamol', 'type' => 'Drop', 'big' => 'Box', 'small' => 'Bottle', 'conv' => 1, 'name' => 'Ace Pediatric Drop 15ml', 'code' => 'ACE-DRP', 'barcode' => '8901001027', 'rack' => 'A-03', 'cost' => 24, 'mrp' => 35, 'alert' => 8, 'auto' => 20, 'big_stock' => 20, 'exp_days' => 315, 'pin' => false],
                ['supplier' => 'Renata', 'category' => 'Antibiotics', 'generic' => 'Amoxicillin', 'type' => 'Syrup', 'big' => 'Box', 'small' => 'Bottle', 'conv' => 1, 'name' => 'Tycil Dry Syrup 100ml', 'code' => 'TYC-100', 'barcode' => '8901001028', 'rack' => 'B-02', 'cost' => 75, 'mrp' => 105, 'alert' => 5, 'auto' => 12, 'big_stock' => 12, 'exp_days' => 220, 'pin' => false],
                ['supplier' => 'Square', 'category' => 'Antibiotics', 'generic' => 'Azithromycin', 'type' => 'Syrup', 'big' => 'Box', 'small' => 'Bottle', 'conv' => 1, 'name' => 'Zimax Suspension 30ml', 'code' => 'ZIM-030', 'barcode' => '8901001029', 'rack' => 'B-03', 'cost' => 98, 'mrp' => 135, 'alert' => 5, 'auto' => 12, 'big_stock' => 11, 'exp_days' => 260, 'pin' => false],
                ['supplier' => 'Incepta', 'category' => 'Endocrinology', 'generic' => 'Metformin', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 30, 'name' => 'Comet 850mg', 'code' => 'COM-850', 'barcode' => '8901001030', 'rack' => 'C-03', 'cost' => 185, 'mrp' => 255, 'alert' => 8, 'auto' => 20, 'big_stock' => 15, 'exp_days' => 340, 'pin' => false],
                ['supplier' => 'Renata', 'category' => 'Cardiovascular', 'generic' => 'Atorvastatin', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 30, 'name' => 'Tavenor 10mg', 'code' => 'TAV-010', 'barcode' => '8901001031', 'rack' => 'C-09', 'cost' => 270, 'mrp' => 360, 'alert' => 6, 'auto' => 15, 'big_stock' => 12, 'exp_days' => 305, 'pin' => false],
                ['supplier' => 'Square', 'category' => 'Fertility Care', 'generic' => 'Folic Acid', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 30, 'name' => 'Folison Prenatal', 'code' => 'FOL-PRN', 'barcode' => '8901001032', 'rack' => 'F-06', 'cost' => 120, 'mrp' => 170, 'alert' => 6, 'auto' => 15, 'big_stock' => 16, 'exp_days' => 385, 'pin' => false],
                ['supplier' => 'Incepta', 'category' => 'Respiratory', 'generic' => 'Salbutamol', 'type' => 'Inhaler', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 1, 'name' => 'Azmasol HFA Inhaler', 'code' => 'AZM-INH', 'barcode' => '8901001033', 'rack' => 'D-04', 'cost' => 195, 'mrp' => 260, 'alert' => 5, 'auto' => 10, 'big_stock' => 9, 'exp_days' => 290, 'pin' => false],
                ['supplier' => 'Renata', 'category' => 'Gastroenterology', 'generic' => 'Esomeprazole', 'type' => 'Inj.', 'big' => 'Box', 'small' => 'Vial', 'conv' => 5, 'name' => 'Maxpro IV 40mg', 'code' => 'MAX-IV40', 'barcode' => '8901001034', 'rack' => 'G-04', 'cost' => 410, 'mrp' => 540, 'alert' => 4, 'auto' => 10, 'big_stock' => 8, 'exp_days' => 210, 'pin' => false],
                ['supplier' => 'Square', 'category' => 'Gastroenterology', 'generic' => 'Omeprazole', 'type' => 'Cap.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 50, 'name' => 'Seclo 40mg', 'code' => 'SEC-040', 'barcode' => '8901001035', 'rack' => 'G-05', 'cost' => 320, 'mrp' => 440, 'alert' => 6, 'auto' => 15, 'big_stock' => 13, 'exp_days' => 360, 'pin' => false],
                ['supplier' => 'Incepta', 'category' => 'Supplements', 'generic' => 'Calcium + Vit D', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 30, 'name' => 'Ostocal-DX', 'code' => 'OST-DX', 'barcode' => '8901001036', 'rack' => 'S-04', 'cost' => 235, 'mrp' => 320, 'alert' => 6, 'auto' => 15, 'big_stock' => 17, 'exp_days' => 395, 'pin' => false],
                ['supplier' => 'Renata', 'category' => 'Respiratory', 'generic' => 'Montelukast', 'type' => 'Tab.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 30, 'name' => 'Provair 5mg Chewable', 'code' => 'PRV-005', 'barcode' => '8901001037', 'rack' => 'D-05', 'cost' => 215, 'mrp' => 290, 'alert' => 5, 'auto' => 12, 'big_stock' => 2, 'exp_days' => 160, 'pin' => false],
                ['supplier' => 'Square', 'category' => 'Fertility Care', 'generic' => 'Progesterone', 'type' => 'Cap.', 'big' => 'Box', 'small' => 'Pcs', 'conv' => 15, 'name' => 'Geston Micronized 200mg', 'code' => 'GES-200', 'barcode' => '8901001038', 'rack' => 'F-07', 'cost' => 490, 'mrp' => 650, 'alert' => 5, 'auto' => 12, 'big_stock' => 10, 'exp_days' => 35, 'pin' => false],
            ];

            $seededProducts = [];
            foreach ($productsData as $p) {
                $smallQty = $p['big_stock'] * $p['conv'];
                $product = Product::query()->create([
                    'company_id' => 1,
                    'supplier_id' => $supplierMap[$p['supplier']],
                    'category_id' => $categories[$p['category']],
                    'generic_id' => $generics[$p['generic']],
                    'product_type_id' => $types[$p['type']],
                    'big_unit_id' => $units[$p['big']],
                    'small_unit_id' => $units[$p['small']],
                    'pack_conversion' => $p['conv'],
                    'name' => $p['name'],
                    'code' => $p['code'],
                    'barcode' => $p['barcode'],
                    'rack_no' => $p['rack'],
                    'unit_price' => $p['cost'],
                    'mrp' => $p['mrp'],
                    'small_price' => round($p['mrp'] / $p['conv'], 4),
                    'alert_quantity' => $p['alert'],
                    'auto_order_quantity' => $p['auto'],
                    'stock_small_qty' => $smallQty,
                    'is_active' => true,
                    'is_pinned_pos' => $p['pin'],
                ]);

                $batch = ProductBatch::query()->create([
                    'company_id' => 1,
                    'product_id' => $product->id,
                    'supplier_id' => $product->supplier_id,
                    'batch_no' => 'B-'.strtoupper(substr($p['code'], 0, 3)).'-26',
                    'mfg_date' => now()->subMonths(2)->toDateString(),
                    'expiry_date' => now()->addDays($p['exp_days'])->toDateString(),
                    'purchased_small_qty' => $smallQty,
                    'remaining_small_qty' => $smallQty,
                    'unit_cost' => $p['cost'],
                ]);

                StockMovement::query()->create([
                    'company_id' => 1,
                    'product_id' => $product->id,
                    'batch_id' => $batch->id,
                    'date' => now()->subDays(3)->toDateString(),
                    'movement_type' => MovementType::Opening,
                    'invoice_no' => 'OPEN-001',
                    'paid_in_small_qty' => $smallQty,
                    'valuation_rate' => $p['cost'],
                    'balance_small_qty' => $smallQty,
                ]);

                $seededProducts[$p['code']] = $product;
            }

            // 5. Seed initial sample Purchase, Sale & Expense Voucher for live reports & charts
            $accounting = app(AccountingService::class);
            $saleService = app(SaleService::class);
            $cashId = $accounting->accountIdByKey('cash');
            $rentId = $accounting->accountIdByKey('rent_expense');

            $samplePurchase = Purchase::query()->create([
                'company_id' => 1,
                'supplier_id' => $supplierMap['Square'],
                'payment_account_id' => $cashId,
                'purchase_type' => 'supplier_wise',
                'invoice_no' => 'PUR-SEED-001',
                'reference_bill_no' => 'SQ-8821',
                'date' => now()->subDays(1)->toDateString(),
                'gross_amount' => 3600,
                'grand_total' => 3600,
                'paid_amount' => 3600,
                'due_amount' => 0,
                'created_by' => $admin->id,
            ]);

            PurchaseItem::query()->create([
                'purchase_id' => $samplePurchase->id,
                'product_id' => $seededProducts['NAPA-500']->id,
                'batch_no' => 'B-NAP-26',
                'expiry_date' => now()->addMonths(14)->toDateString(),
                'big_qty' => 20,
                'small_qty' => 0,
                'unit_price' => 180,
                'mrp' => 250,
                'subtotal' => 3600,
            ]);

            $accounting->postBalancedVoucher(
                VoucherType::Purchase,
                [
                    'company_id' => 1,
                    'date' => now()->subDays(1)->toDateString(),
                    'reference' => 'PUR-SEED-001',
                    'narration' => 'Initial stock replenishment from Square Pharmaceuticals',
                    'created_by' => $admin->id,
                ],
                [
                    ['account_id' => $accounting->accountIdByKey('purchase'), 'debit' => 3600.0, 'credit' => 0.0],
                    ['account_id' => $cashId, 'debit' => 0.0, 'credit' => 3600.0],
                ],
            );

            $accounting->postBalancedVoucher(
                VoucherType::OtherPayment,
                [
                    'company_id' => 1,
                    'date' => now()->subDays(1)->toDateString(),
                    'reference' => 'RENT-DEC',
                    'narration' => 'Monthly pharmacy facility rent',
                    'created_by' => $admin->id,
                ],
                [
                    ['account_id' => $rentId, 'debit' => 1500.0, 'credit' => 0.0],
                    ['account_id' => $cashId, 'debit' => 0.0, 'credit' => 1500.0],
                ],
            );

            // Seed one cash POS sale and one credit customer sale so Due Customers & Sales Profit work out of the box
            $saleService->create([
                'customer_id' => $walkIn->id,
                'sale_channel' => 'pos',
                'date' => now()->toDateString(),
                'paid_amount' => 500,
                'received_amount' => 500,
                'payment_account_id' => $cashId,
                'created_by' => $admin->id,
                'items' => [
                    ['product_id' => $seededProducts['NAPA-500']->id, 'big_qty' => 2, 'small_qty' => 0],
                ],
            ]);

            $saleService->create([
                'customer_id' => $customer1->id,
                'sale_channel' => 'standard',
                'date' => now()->toDateString(),
                'paid_amount' => 1000,
                'received_amount' => 1000,
                'payment_account_id' => $cashId,
                'created_by' => $admin->id,
                'items' => [
                    ['product_id' => $seededProducts['PROG-250']->id, 'big_qty' => 1, 'small_qty' => 0],
                ],
            ]);
        }
    }
}
