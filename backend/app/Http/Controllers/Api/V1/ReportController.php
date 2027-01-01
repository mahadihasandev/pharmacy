<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\PartyType;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Services\PartyService;
use App\Support\ErpCache;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReportController
{
    use ApiResponse;

    public function __construct(private readonly PartyService $partyService) {}

    public function salesProfit(Request $request): JsonResponse
    {
        $sales = Sale::query()
            ->with('customer:id,name,mobile')
            ->when($request->query('from_date'), fn ($q, $d) => $q->whereDate('date', '>=', (string) $d))
            ->when($request->query('to_date'), fn ($q, $d) => $q->whereDate('date', '<=', (string) $d))
            ->when($request->query('status') === 'due', fn ($q) => $q->where('due_amount', '>', 0))
            ->when($request->query('status') === 'paid', fn ($q) => $q->where('due_amount', '<=', 0))
            ->orderByDesc('date')
            ->limit(200)
            ->get()
            ->map(fn (Sale $s): array => [
                'id' => $s->id,
                'date' => $s->date->toDateString(),
                'invoice_no' => $s->invoice_no,
                'customer_name' => $s->customer->name,
                'gross_amount' => (float) $s->gross_amount,
                'discount_amount' => (float) ($s->discount_amount + $s->spl_discount_amount),
                'total_vat' => (float) $s->total_vat,
                'net_sale' => round((float) $s->grand_total - (float) $s->total_vat, 2),
                'grand_total' => (float) $s->grand_total,
                'cost' => (float) $s->total_cost,
                'estimated_profit' => round(((float) $s->grand_total - (float) $s->total_vat) - (float) $s->total_cost, 2),
                'paid_amount' => (float) $s->paid_amount,
                'due_amount' => (float) $s->due_amount,
            ]);

        return $this->success($sales);
    }

    public function purchaseSummary(Request $request): JsonResponse
    {
        $purchases = Purchase::query()
            ->with('supplier:id,name')
            ->when($request->query('from_date'), fn ($q, $d) => $q->whereDate('date', '>=', (string) $d))
            ->when($request->query('to_date'), fn ($q, $d) => $q->whereDate('date', '<=', (string) $d))
            ->orderByDesc('date')
            ->limit(200)
            ->get()
            ->map(fn (Purchase $p): array => [
                'id' => $p->id,
                'date' => $p->date->toDateString(),
                'invoice_no' => $p->invoice_no,
                'purchase_type' => $p->purchase_type,
                'supplier_name' => $p->supplier->name,
                'gross_amount' => (float) $p->gross_amount,
                'discount_amount' => (float) ($p->discount_amount + $p->spl_discount_amount),
                'grand_total' => (float) $p->grand_total,
                'paid_amount' => (float) $p->paid_amount,
                'due_amount' => (float) $p->due_amount,
            ]);

        return $this->success($purchases);
    }

    public function stockAlert(): JsonResponse
    {
        $rows = ErpCache::remember('reports', 'stock_alert', 180, static fn (): array => Product::query()
            ->with(['supplier:id,name,mobile', 'bigUnit:id,name'])
            ->where('is_active', true)
            ->whereRaw('stock_small_qty <= (alert_quantity * pack_conversion)')
            ->orderBy('stock_small_qty')
            ->get()
            ->map(fn (Product $p): array => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'supplier_name' => $p->supplier->name,
                'supplier_mobile' => $p->supplier->mobile,
                'alert_quantity' => $p->alert_quantity,
                'available_quantity' => $p->bigStockFloat(),
                'unit' => $p->bigUnit->name,
            ])
            ->all());

        return $this->success($rows);
    }

    public function dueCustomers(): JsonResponse
    {
        $rows = ErpCache::remember('reports', 'due_customers', 180, fn (): array => $this->partyService->list(PartyType::Customer->value)
            ->map(fn (Party $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'mobile' => $c->mobile,
                'type' => $c->is_walk_in ? 'Cash/Walk-in' : 'Registered',
                'due_amount' => (float) $c->getAttribute('current_due'),
            ])
            ->filter(fn (array $row): bool => $row['due_amount'] > 0)
            ->sortByDesc('due_amount')
            ->values()
            ->all());

        return $this->success($rows);
    }
}
