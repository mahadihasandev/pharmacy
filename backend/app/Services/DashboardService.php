<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PartyType;
use App\Models\Company;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\VoucherEntry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class DashboardService
{
    public const CACHE_KEY = 'erp.dashboard.overview';

    public function __construct(
        private readonly PartyService $partyService,
        private readonly InventoryService $inventoryService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(3), function (): array {
            $today = now()->toDateString();
            $monthStart = now()->startOfMonth()->toDateString();

            $purchaseAgg = Purchase::query()
                ->selectRaw(
                    'COALESCE(SUM(CASE WHEN date = ? THEN grand_total ELSE 0 END), 0) as today_total, '
                    .'COALESCE(SUM(CASE WHEN date >= ? THEN grand_total ELSE 0 END), 0) as month_total, '
                    .'COALESCE(SUM(grand_total), 0) as all_total',
                    [$today, $monthStart],
                )
                ->first();
            $todayPurchase = (float) ($purchaseAgg->today_total ?? 0);
            $monthPurchase = (float) ($purchaseAgg->month_total ?? 0);
            $allTimePurchase = (float) ($purchaseAgg->all_total ?? 0);

            $saleAgg = Sale::query()
                ->where('date', '>=', $monthStart)
                ->selectRaw(
                    'SUM(CASE WHEN date = ? THEN 1 ELSE 0 END) as today_invoices, '
                    .'COALESCE(SUM(CASE WHEN date = ? THEN grand_total ELSE 0 END), 0) as today_net, '
                    .'COALESCE(SUM(CASE WHEN date = ? THEN gross_amount ELSE 0 END), 0) as today_gross, '
                    .'COALESCE(SUM(CASE WHEN date = ? THEN (discount_amount + spl_discount_amount) ELSE 0 END), 0) as today_discount, '
                    .'COALESCE(SUM(CASE WHEN date = ? THEN total_cost ELSE 0 END), 0) as today_cost, '
                    .'COALESCE(SUM(grand_total), 0) as month_net, '
                    .'COALESCE(SUM(gross_amount), 0) as month_gross, '
                    .'COALESCE(SUM(total_cost), 0) as month_cost',
                    [$today, $today, $today, $today, $today],
                )
                ->first();

            $monthSaleReturns = (float) SaleReturn::query()->where('date', '>=', $monthStart)->sum('total_return_amount');

            $expenseBreakdown = DB::table('voucher_entries as ve')
                ->join('accounts as a', 'a.id', '=', 've.account_id')
                ->join('account_subsidiaries as s', 's.id', '=', 'a.account_subsidiary_id')
                ->join('account_controls as c', 'c.id', '=', 's.account_control_id')
                ->join('account_groups as g', 'g.id', '=', 'c.account_group_id')
                ->where('ve.date', '>=', $monthStart)
                ->where('g.name', 'Expenses')
                ->groupBy(['a.id', 'a.name'])
                ->selectRaw('a.name, COALESCE(SUM(ve.debit - ve.credit), 0) as total')
                ->get()
                ->map(static fn ($row): array => [
                    'name' => (string) $row->name,
                    'amount' => round((float) $row->total, 2),
                ])
                ->all();

            $monthExpense = round(array_sum(array_column($expenseBreakdown, 'amount')), 2);
            $expenseBreakdown = array_values(array_filter(
                $expenseBreakdown,
                static fn (array $row): bool => $row['amount'] > 0,
            ));

            $todayNetSale = (float) ($saleAgg->today_net ?? 0);
            $todayProfit = round($todayNetSale - (float) ($saleAgg->today_cost ?? 0), 2);
            $monthNetSale = (float) ($saleAgg->month_net ?? 0);
            $monthEstimatedProfit = round($monthNetSale - (float) ($saleAgg->month_cost ?? 0) - $monthSaleReturns - $monthExpense, 2);

            $lowStockProducts = Product::query()
                ->with(['supplier:id,name', 'bigUnit:id,name'])
                ->where('is_active', true)
                ->whereRaw('stock_small_qty <= (alert_quantity * pack_conversion)')
                ->orderBy('stock_small_qty')
                ->limit(15)
                ->get()
                ->map(fn (Product $p): array => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'code' => $p->code,
                    'supplier' => $p->supplier->name,
                    'stock_big' => $p->bigStockFloat(),
                    'alert_quantity' => $p->alert_quantity,
                    'unit' => $p->bigUnit->name,
                ])
                ->all();

            $expiryAlerts = $this->inventoryService->expiryReport(90);

            $dueCustomers = $this->partyService->list(PartyType::Customer->value)
                ->map(fn (Party $c): array => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'mobile' => $c->mobile,
                    'due_amount' => (float) $c->getAttribute('current_due'),
                ])
                ->filter(fn (array $row): bool => $row['due_amount'] > 0)
                ->sortByDesc('due_amount')
                ->values()
                ->all();

            $chartStart = now()->subDays(6)->toDateString();
            $salesByDay = Sale::query()
                ->where('date', '>=', $chartStart)
                ->selectRaw('date, COALESCE(SUM(grand_total), 0) as total')
                ->groupBy('date')
                ->get()
                ->keyBy(fn (Sale $s): string => $s->date->toDateString());

            $entriesByDay = VoucherEntry::query()
                ->where('date', '>=', $chartStart)
                ->selectRaw('date, COALESCE(SUM(debit), 0) as debit, COALESCE(SUM(credit), 0) as credit')
                ->groupBy('date')
                ->get()
                ->keyBy(fn (VoucherEntry $v): string => $v->date->toDateString());

            $chartSeries = [];
            $dailySalesSeries = [];
            for ($i = 6; $i >= 0; $i--) {
                $d = now()->subDays($i);
                $ds = $d->toDateString();
                $dayTotals = $entriesByDay->get($ds);
                $saleTotal = round((float) ($salesByDay->get($ds)?->total ?? 0), 2);

                $chartSeries[] = [
                    'label' => $d->format('M d'),
                    'debit' => round((float) ($dayTotals?->debit ?? 0), 2),
                    'credit' => round((float) ($dayTotals?->credit ?? 0), 2),
                ];
                $dailySalesSeries[] = [
                    'label' => $d->format('M d'),
                    'amount' => $saleTotal,
                ];
            }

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

            return [
                'company_name' => $company['name'],
                'currency' => $company['currency_symbol'],
                'today' => [
                    'purchase' => round($todayPurchase, 2),
                    'month_purchase' => round($monthPurchase, 2),
                    'sale_net' => round($todayNetSale, 2),
                    'sale_gross' => round((float) ($saleAgg->today_gross ?? 0), 2),
                    'sale_profit' => $todayProfit,
                    'sale_discount' => round((float) ($saleAgg->today_discount ?? 0), 2),
                    'month_expense' => round($monthExpense, 2),
                    'total_purchase' => round($allTimePurchase, 2),
                    'invoices_count' => (int) ($saleAgg->today_invoices ?? 0),
                ],
                'monthly' => [
                    'sale_net' => round($monthNetSale, 2),
                    'sale_gross' => round((float) ($saleAgg->month_gross ?? 0), 2),
                    'purchase' => round($monthPurchase, 2),
                    'estimated_profit' => $monthEstimatedProfit,
                    'total_products' => Product::query()->where('is_active', true)->count(),
                ],
                'alerts' => [
                    'expiring_soon_count' => count($expiryAlerts),
                    'low_stock_count' => count($lowStockProducts),
                    'due_customers_count' => count($dueCustomers),
                    'due_customers_total' => round(array_sum(array_column($dueCustomers, 'due_amount')), 2),
                ],
                'charts' => [
                    'debit_credit' => $chartSeries,
                    'daily_sales' => $dailySalesSeries,
                    'expenses' => $expenseBreakdown,
                ],
                'alert_lists' => [
                    'expiry' => array_slice($expiryAlerts, 0, 6),
                    'low_stock' => array_slice($lowStockProducts, 0, 6),
                    'due_customers' => array_slice($dueCustomers, 0, 6),
                ],
            ];
        });
    }
}
