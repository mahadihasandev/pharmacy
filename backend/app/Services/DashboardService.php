<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PartyType;
use App\Models\Company;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\VoucherEntry;
use Illuminate\Support\Facades\Cache;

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

            $todayPurchase = (float) Purchase::query()->whereDate('date', $today)->sum('grand_total');
            $monthPurchase = (float) Purchase::query()->whereDate('date', '>=', $monthStart)->sum('grand_total');
            $allTimePurchase = (float) Purchase::query()->sum('grand_total');

            $todaySaleAgg = Sale::query()
                ->whereDate('date', $today)
                ->selectRaw('COUNT(*) as invoices, COALESCE(SUM(grand_total), 0) as net, COALESCE(SUM(gross_amount), 0) as gross, COALESCE(SUM(discount_amount + spl_discount_amount), 0) as discount, COALESCE(SUM(total_cost), 0) as cost')
                ->first();

            $monthSaleAgg = Sale::query()
                ->whereDate('date', '>=', $monthStart)
                ->selectRaw('COALESCE(SUM(grand_total), 0) as net, COALESCE(SUM(gross_amount), 0) as gross, COALESCE(SUM(total_cost), 0) as cost')
                ->first();

            $monthSaleReturns = (float) SaleReturn::query()->whereDate('date', '>=', $monthStart)->sum('total_return_amount');

            $monthExpense = (float) VoucherEntry::query()
                ->whereDate('date', '>=', $monthStart)
                ->whereHas('account.subsidiary.control.group', fn ($q) => $q->where('name', 'Expenses'))
                ->selectRaw('COALESCE(SUM(debit - credit), 0) as net')
                ->value('net');

            $todayNetSale = (float) ($todaySaleAgg->net ?? 0);
            $todayProfit = round($todayNetSale - (float) ($todaySaleAgg->cost ?? 0), 2);
            $monthNetSale = (float) ($monthSaleAgg->net ?? 0);
            $monthEstimatedProfit = round($monthNetSale - (float) ($monthSaleAgg->cost ?? 0) - $monthSaleReturns - $monthExpense, 2);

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

            $expenseBreakdown = VoucherEntry::query()
                ->with('account:id,name')
                ->whereDate('date', '>=', $monthStart)
                ->whereHas('account.subsidiary.control.group', fn ($q) => $q->where('name', 'Expenses'))
                ->groupBy('account_id')
                ->selectRaw('account_id, COALESCE(SUM(debit - credit), 0) as total')
                ->get()
                ->map(fn ($row): array => [
                    'name' => $row->account->name,
                    'amount' => round((float) $row->total, 2),
                ])
                ->filter(fn (array $row): bool => $row['amount'] > 0)
                ->values()
                ->all();

            $company = Company::query()->first();

            return [
                'company_name' => $company?->name ?? 'Infinite Pharma',
                'currency' => $company?->currency_symbol ?? '৳',
                'today' => [
                    'purchase' => round($todayPurchase, 2),
                    'month_purchase' => round($monthPurchase, 2),
                    'sale_net' => round($todayNetSale, 2),
                    'sale_gross' => round((float) ($todaySaleAgg->gross ?? 0), 2),
                    'sale_profit' => $todayProfit,
                    'sale_discount' => round((float) ($todaySaleAgg->discount ?? 0), 2),
                    'month_expense' => round($monthExpense, 2),
                    'total_purchase' => round($allTimePurchase, 2),
                    'invoices_count' => (int) ($todaySaleAgg->invoices ?? 0),
                ],
                'monthly' => [
                    'sale_net' => round($monthNetSale, 2),
                    'sale_gross' => round((float) ($monthSaleAgg->gross ?? 0), 2),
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
