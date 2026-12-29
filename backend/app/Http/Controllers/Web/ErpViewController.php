<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\UserRole;
use App\Http\Resources\PartyResource;
use App\Http\Resources\ProductResource;
use App\Http\Resources\UserResource;
use App\Models\Account;
use App\Models\Company;
use App\Models\PosHold;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\CatalogService;
use App\Services\DashboardService;
use App\Services\PartyService;
use App\Support\ErpCache;
use App\Support\Permissions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

final class ErpViewController
{
    /**
     * @var array<string, array{view: string, title: string, permission: string|null}>
     */
    private const PAGES = [
        'dashboard' => ['view' => 'erp.dashboard', 'title' => 'Dashboard', 'permission' => 'dashboard.view'],
        'pos' => ['view' => 'erp.pos', 'title' => 'POS Terminal', 'permission' => 'pos.access'],
        'sales' => ['view' => 'erp.sales', 'title' => 'Sales & Returns', 'permission' => 'sales.manage'],
        'purchases' => ['view' => 'erp.purchases', 'title' => 'Purchases', 'permission' => 'purchases.manage'],
        'products' => ['view' => 'erp.products', 'title' => 'Medicines & Catalog', 'permission' => 'products.manage'],
        'inventory' => ['view' => 'erp.inventory', 'title' => 'Stock & Batches', 'permission' => 'inventory.manage'],
        'parties' => ['view' => 'erp.parties', 'title' => 'Customers & Suppliers', 'permission' => 'parties.manage'],
        'accounting' => ['view' => 'erp.accounting', 'title' => 'Accounting & COA', 'permission' => 'accounting.manage'],
        'reports' => ['view' => 'erp.reports', 'title' => 'Business Analytics', 'permission' => 'reports.view'],
        'accounts' => ['view' => 'erp.accounts', 'title' => 'Employee Accounts', 'permission' => '__admin__'],
        'settings' => ['view' => 'erp.settings', 'title' => 'Settings', 'permission' => null],
    ];

    /**
     * @var array<int, array{section: string, items: array<int, array{href: string, label: string, icon: string, permission: string|null}>}>
     */
    private const NAV_GROUPS = [
        [
            'section' => 'OVERVIEW',
            'items' => [
                ['href' => '/', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'permission' => 'dashboard.view'],
            ],
        ],
        [
            'section' => 'OPERATIONS',
            'items' => [
                ['href' => '/pos', 'label' => 'POS Terminal', 'icon' => 'shopping-cart', 'permission' => 'pos.access'],
                ['href' => '/sales', 'label' => 'Sales & Returns', 'icon' => 'receipt', 'permission' => 'sales.manage'],
                ['href' => '/purchases', 'label' => 'Purchases', 'icon' => 'shopping-bag', 'permission' => 'purchases.manage'],
            ],
        ],
        [
            'section' => 'INVENTORY',
            'items' => [
                ['href' => '/products', 'label' => 'Medicines & Catalog', 'icon' => 'pill', 'permission' => 'products.manage'],
                ['href' => '/inventory', 'label' => 'Stock & Batches', 'icon' => 'boxes', 'permission' => 'inventory.manage'],
            ],
        ],
        [
            'section' => 'FINANCE & PARTIES',
            'items' => [
                ['href' => '/parties', 'label' => 'Customers & Suppliers', 'icon' => 'users', 'permission' => 'parties.manage'],
                ['href' => '/accounting', 'label' => 'Accounting & COA', 'icon' => 'book-open', 'permission' => 'accounting.manage'],
            ],
        ],
        [
            'section' => 'ANALYTICS',
            'items' => [
                ['href' => '/reports', 'label' => 'Business Analytics', 'icon' => 'bar-chart-3', 'permission' => 'reports.view'],
            ],
        ],
        [
            'section' => 'SYSTEM',
            'items' => [
                ['href' => '/accounts', 'label' => 'Employee Accounts', 'icon' => 'shield-check', 'permission' => '__admin__'],
                ['href' => '/settings', 'label' => 'Settings', 'icon' => 'settings', 'permission' => null],
            ],
        ],
    ];

    private const HEADER_QUICK_ACTIONS = [
        ['href' => '/pos', 'match' => '/pos', 'label' => 'POS Terminal', 'permission' => 'pos.access'],
        ['href' => '/purchases?tab=create', 'match' => '/purchases', 'label' => 'New Purchase', 'permission' => 'purchases.manage'],
        ['href' => '/accounting?tab=vouchers', 'match' => '/accounting', 'label' => 'Vouchers', 'permission' => 'accounting.manage'],
    ];

    public function __construct(
        private readonly DashboardService $dashboardService,
        private readonly CatalogService $catalogService,
        private readonly PartyService $partyService,
        private readonly AccountingService $accountingService,
    ) {}

    public function show(Request $request, string $page = 'dashboard'): View
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return view('erp.auth');
        }

        $config = self::PAGES[$page] ?? self::PAGES['dashboard'];
        $allowed = $this->canAccess($user, $config['permission']);

        $company = Cache::remember('erp.company.summary', now()->addMinutes(10), static function (): array {
            $c = Company::query()->first();

            return [
                'name' => $c?->name ?? 'Infinite Pharma',
                'business_type' => $c?->business_type ?? '',
                'phone' => $c?->phone ?? '',
                'email' => $c?->email ?? '',
                'currency_symbol' => $c?->currency_symbol ?? '৳',
                'vat_no' => $c?->vat_no ?? '',
                'address' => $c?->address ?? '',
                'sale_note' => $c?->sale_note ?? '',
            ];
        });
        $navGroups = $this->visibleNavGroups($user);
        $quickActions = array_values(array_filter(
            self::HEADER_QUICK_ACTIONS,
            fn (array $a): bool => $this->canAccess($user, $a['permission']),
        ));

        $shared = [
            'currentUser' => $user,
            'isAdmin' => $user->role === UserRole::Admin,
            'companyName' => $company['name'],
            'currency' => $company['currency_symbol'],
            'navGroups' => $navGroups,
            'quickActions' => $quickActions,
            'currentPath' => '/'.ltrim($request->path(), '/'),
            'pageTitle' => $config['title'],
            'canManageSettings' => $this->canAccess($user, 'settings.manage'),
            'canViewSales' => $this->canAccess($user, 'sales.manage'),
            'canManageInventory' => $this->canAccess($user, 'inventory.manage'),
            'canViewReports' => $this->canAccess($user, 'reports.view'),
            'canManageAccounting' => $this->canAccess($user, 'accounting.manage'),
            'canAccessPos' => $this->canAccess($user, 'pos.access'),
        ];

        if ($shared['currentPath'] === '//') {
            $shared['currentPath'] = '/';
        }

        if (! $allowed) {
            return view('erp.restricted', $shared);
        }

        if ($page === 'dashboard') {
            $shared['overview'] = $this->dashboardService->overview();
            $shared['recentSales'] = ErpCache::remember('sales', 'recent_7', 180, static fn (): array => Sale::query()
                ->with(['customer:id,name,mobile', 'paymentAccount:id,name'])
                ->withCount('items')
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->limit(7)
                ->get()
                ->map(fn (Sale $s): array => [
                    'id' => $s->id,
                    'invoice_no' => $s->invoice_no,
                    'sale_channel' => $s->sale_channel,
                    'date' => $s->date->toDateString(),
                    'customer_name' => $s->customer->name,
                    'payment_account' => $s->paymentAccount?->name ?? 'Cash',
                    'items_count' => $s->items_count,
                    'grand_total' => (float) $s->grand_total,
                    'paid_amount' => (float) $s->paid_amount,
                    'due_amount' => (float) $s->due_amount,
                ])
                ->all());
        }

        if ($page === 'pos') {
            $shared['posInit'] = [
                'customers' => $this->cachedParties('customer'),
                'suppliers' => $this->cachedParties('supplier'),
                'lookups' => $this->catalogService->lookups(),
                'accounts' => $this->cachedAccounts(true),
                'holds' => ErpCache::remember('pos_holds', "user.{$user->id}", 180, static fn (): array => PosHold::query()
                    ->with('customer:id,name')
                    ->where('user_id', $user->id)
                    ->orderByDesc('id')
                    ->limit(30)
                    ->get()
                    ->map(fn (PosHold $h): array => [
                        'id' => $h->id,
                        'customer_id' => $h->customer_id,
                        'customer' => $h->customer ? ['id' => $h->customer->id, 'name' => $h->customer->name] : null,
                        'reference' => $h->reference,
                        'cart_payload' => $h->cart_payload,
                    ])
                    ->all()),
                'products' => $this->cachedProducts(true, 24, 'pos.default.24'),
            ];
        } elseif ($page === 'products') {
            $shared['pageInit'] = [
                'products' => $this->cachedProducts(false, 50, 'products.default.50'),
                'lookups' => $this->catalogService->lookups(),
                'suppliers' => $this->cachedParties('supplier'),
            ];
        } elseif ($page === 'inventory') {
            $shared['pageInit'] = [
                'stock' => ErpCache::remember('inventory', 'stock.'.md5('[]'), 180, static fn (): array => Product::query()
                    ->with(['supplier:id,name', 'bigUnit:id,name', 'smallUnit:id,name'])
                    ->orderBy('name')
                    ->get()
                    ->map(fn (Product $p): array => [
                        'id' => $p->id,
                        'code' => $p->code,
                        'name' => $p->name,
                        'supplier_name' => $p->supplier->name,
                        'big_unit' => $p->bigUnit->name,
                        'small_unit' => $p->smallUnit->name,
                        'pack_conversion' => $p->pack_conversion,
                        'stock_small_qty' => $p->stock_small_qty,
                        'big_stock_float' => $p->bigStockFloat(),
                        'bonus_small_qty' => $p->bonus_small_qty,
                        'unit_price' => (float) $p->unit_price,
                        'mrp' => (float) $p->mrp,
                        'mrp_stock_value' => round(($p->stock_small_qty / max(1, $p->pack_conversion)) * (float) $p->mrp, 2),
                        'cost_stock_value' => round(($p->stock_small_qty / max(1, $p->pack_conversion)) * (float) $p->unit_price, 2),
                        'is_low_stock' => $p->isLowStock(),
                    ])
                    ->all()),
            ];
        } elseif ($page === 'sales') {
            $shared['pageInit'] = [
                'sales' => ErpCache::remember('sales', 'list', 180, static fn (): array => Sale::query()
                    ->with(['customer:id,name,mobile', 'paymentAccount:id,name'])
                    ->withCount('items')
                    ->orderByDesc('date')
                    ->orderByDesc('id')
                    ->limit(100)
                    ->get()
                    ->map(fn (Sale $s): array => [
                        'id' => $s->id,
                        'invoice_no' => $s->invoice_no,
                        'sale_channel' => $s->sale_channel,
                        'date' => $s->date->toDateString(),
                        'customer_id' => $s->customer_id,
                        'customer_name' => $s->customer->name,
                        'customer_mobile' => $s->customer->mobile,
                        'payment_account' => $s->paymentAccount?->name,
                        'items_count' => $s->items_count,
                        'gross_amount' => (float) $s->gross_amount,
                        'discount_amount' => (float) ($s->discount_amount + $s->spl_discount_amount),
                        'total_vat' => (float) $s->total_vat,
                        'grand_total' => (float) $s->grand_total,
                        'total_cost' => (float) $s->total_cost,
                        'estimated_profit' => round((float) $s->grand_total - (float) $s->total_cost, 2),
                        'paid_amount' => (float) $s->paid_amount,
                        'due_amount' => (float) $s->due_amount,
                        'change_amount' => (float) $s->change_amount,
                    ])
                    ->all()),
            ];
        } elseif ($page === 'purchases') {
            $shared['pageInit'] = [
                'purchases' => ErpCache::remember('purchases', 'list', 180, static fn (): array => Purchase::query()
                    ->with(['supplier:id,name', 'paymentAccount:id,name'])
                    ->withCount('items')
                    ->orderByDesc('date')
                    ->orderByDesc('id')
                    ->limit(100)
                    ->get()
                    ->map(fn (Purchase $p): array => [
                        'id' => $p->id,
                        'invoice_no' => $p->invoice_no,
                        'reference_bill_no' => $p->reference_bill_no,
                        'purchase_type' => $p->purchase_type,
                        'date' => $p->date->toDateString(),
                        'supplier_id' => $p->supplier_id,
                        'supplier_name' => $p->supplier->name,
                        'payment_account' => $p->paymentAccount?->name,
                        'items_count' => $p->items_count,
                        'gross_amount' => (float) $p->gross_amount,
                        'discount_amount' => (float) ($p->discount_amount + $p->spl_discount_amount),
                        'grand_total' => (float) $p->grand_total,
                        'paid_amount' => (float) $p->paid_amount,
                        'due_amount' => (float) $p->due_amount,
                    ])
                    ->all()),
                'suppliers' => $this->cachedParties('supplier'),
                'products' => $this->cachedProducts(true, 50, 'products.active.50'),
                'accounts' => $this->cachedAccounts(true),
            ];
        } elseif ($page === 'parties') {
            $shared['pageInit'] = [
                'customers' => $this->cachedParties('customer'),
                'suppliers' => $this->cachedParties('supplier'),
            ];
        } elseif ($page === 'accounting') {
            $shared['pageInit'] = [
                'coa' => $this->accountingService->chartOfAccounts(),
                'accounts' => $this->cachedAccounts(false),
            ];
        } elseif ($page === 'accounts') {
            $shared['pageInit'] = ErpCache::remember('users', 'directory', 300, static fn (): array => [
                'users' => UserResource::collection(User::query()->orderBy('name')->get())->resolve(),
                'permissions_catalog' => Permissions::catalog(),
                'designations' => Permissions::designations(),
            ]);
        } elseif ($page === 'settings') {
            $shared['pageInit'] = [
                'company' => $company,
            ];
        }

        return view($config['view'], $shared);
    }

    /** @return array<int, array<string, mixed>> */
    private function cachedParties(string $type): array
    {
        return Cache::remember(
            "erp.parties.{$type}",
            now()->addMinutes(5),
            fn (): array => PartyResource::collection($this->partyService->list($type, null))->resolve(),
        );
    }

    /** @return array<int, array<string, mixed>> */
    private function cachedAccounts(bool $paymentOnly): array
    {
        $cacheKey = $paymentOnly ? 'erp.accounts.list.payment' : 'erp.accounts.list.all';

        return Cache::remember(
            $cacheKey,
            now()->addMinutes(15),
            static fn (): array => Account::query()
                ->with('subsidiary.control.group')
                ->when($paymentOnly, fn ($q) => $q->where('is_payment_account', true))
                ->where('is_active', true)
                ->orderBy('code')
                ->get()
                ->map(fn (Account $a): array => [
                    'id' => $a->id,
                    'code' => $a->code,
                    'name' => $a->name,
                    'group' => $a->subsidiary->control->group->name,
                    'control' => $a->subsidiary->control->name,
                    'subsidiary' => $a->subsidiary->name,
                    'is_payment_account' => $a->is_payment_account,
                    'opening_balance' => (float) $a->opening_balance,
                ])
                ->all(),
        );
    }

    /** @return array<int, array<string, mixed>> */
    private function cachedProducts(bool $activeOnly, int $perPage, string $key): array
    {
        $filters = ['per_page' => $perPage];
        if ($activeOnly) {
            $filters['active_only'] = '1';
        }

        return ErpCache::remember(
            'catalog',
            $key,
            180,
            fn (): array => ProductResource::collection(
                $this->catalogService->paginateProducts($filters)->getCollection(),
            )->resolve(),
        );
    }

    private function canAccess(User $user, ?string $permission): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }
        if ($permission === '__admin__') {
            return false;
        }
        if ($permission === null) {
            return true;
        }

        return $user->hasPermission($permission);
    }

    /**
     * @return array<int, array{section: string, items: array<int, array{href: string, label: string, icon: string, permission: string|null}>}>
     */
    private function visibleNavGroups(User $user): array
    {
        $visible = [];
        foreach (self::NAV_GROUPS as $group) {
            $items = array_values(array_filter(
                $group['items'],
                fn (array $item): bool => $this->canAccess($user, $item['permission']),
            ));
            if ($items !== []) {
                $visible[] = [
                    'section' => $group['section'],
                    'items' => $items,
                ];
            }
        }

        return $visible;
    }
}
