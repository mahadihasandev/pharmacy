<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Inventory\StockAdjustmentRequest;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Services\InventoryService;
use App\Support\ErpCache;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InventoryController
{
    use ApiResponse;

    public function __construct(private readonly InventoryService $inventoryService) {}

    public function stockInHand(Request $request): JsonResponse
    {
        $query = $request->query();
        $fetcher = static fn (): array => Product::query()
            ->with(['supplier:id,name', 'bigUnit:id,name', 'smallUnit:id,name'])
            ->filter($query)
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
            ->all();

        $products = empty($query['search'])
            ? ErpCache::remember('inventory', 'stock.'.md5(json_encode($query) ?: ''), 180, $fetcher)
            : $fetcher();

        return $this->success($products);
    }

    public function batchDetails(Request $request): JsonResponse
    {
        $productId = $request->query('product_id') ? (int) $request->query('product_id') : 0;
        $onlyAvailable = $request->query('only_available') === '1';

        $fetcher = static fn (): array => ProductBatch::query()
            ->with(['product:id,name,code,pack_conversion', 'supplier:id,name'])
            ->when($productId > 0, fn ($q) => $q->where('product_id', $productId))
            ->when($onlyAvailable, fn ($q) => $q->where('remaining_small_qty', '>', 0))
            ->orderBy('expiry_date')
            ->limit(200)
            ->get()
            ->map(function (ProductBatch $b): array {
                $conv = max(1, $b->product->pack_conversion);
                $expiryStatus = 'no_expiry';
                if ($b->expiry_date !== null) {
                    if ($b->expiry_date->isPast()) {
                        $expiryStatus = 'expired';
                    } elseif ($b->expiry_date->lte(now()->addDays(90))) {
                        $expiryStatus = 'expiring_soon';
                    } else {
                        $expiryStatus = 'valid';
                    }
                }

                return [
                    'id' => $b->id,
                    'product_name' => $b->product->name,
                    'product_code' => $b->product->code,
                    'supplier_name' => $b->supplier->name,
                    'batch_no' => $b->batch_no,
                    'expiry_date' => $b->expiry_date?->toDateString(),
                    'purchased_big_qty' => round($b->purchased_small_qty / $conv, 2),
                    'sold_big_qty' => round($b->sold_small_qty / $conv, 2),
                    'remaining_big_qty' => round($b->remaining_small_qty / $conv, 2),
                    'bonus_big_qty' => round($b->bonus_small_qty / $conv, 2),
                    'expiry_status' => $expiryStatus,
                ];
            })
            ->all();

        $batches = $productId === 0
            ? ErpCache::remember('inventory', 'batches.'.($onlyAvailable ? 'avail' : 'all'), 180, $fetcher)
            : $fetcher();

        return $this->success($batches);
    }

    public function expiryReport(Request $request): JsonResponse
    {
        $days = min(max((int) $request->query('days', 90), 1), 730);

        return $this->success($this->inventoryService->expiryReport($days));
    }

    public function itemLedger(Request $request): JsonResponse
    {
        $productId = (int) $request->query('product_id', 0);
        if ($productId <= 0) {
            return $this->success([]);
        }

        $movements = StockMovement::query()
            ->with('product:id,name,code,pack_conversion')
            ->where('product_id', $productId)
            ->orderBy('date')
            ->orderBy('id')
            ->get()
            ->map(function (StockMovement $m): array {
                $conv = max(1, $m->product->pack_conversion);

                return [
                    'id' => $m->id,
                    'date' => $m->date->toDateString(),
                    'movement_type' => $m->movement_type->value,
                    'invoice_no' => $m->invoice_no,
                    'paid_in_big' => round($m->paid_in_small_qty / $conv, 2),
                    'bonus_in_big' => round($m->bonus_in_small_qty / $conv, 2),
                    'out_big' => round($m->out_small_qty / $conv, 2),
                    'valuation_rate' => (float) $m->valuation_rate,
                    'balance_big' => round($m->balance_small_qty / $conv, 2),
                ];
            });

        return $this->success($movements);
    }

    public function adjustmentsIndex(): JsonResponse
    {
        $adjustments = ErpCache::remember('inventory', 'adjustments', 180, static fn (): array => StockAdjustment::query()
            ->withCount('items')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (StockAdjustment $a): array => [
                'id' => $a->id,
                'invoice_no' => $a->invoice_no,
                'date' => $a->date->toDateString(),
                'type' => $a->type,
                'note' => $a->note,
                'items_count' => $a->items_count,
            ])
            ->all());

        return $this->success($adjustments);
    }

    public function adjustmentsStore(StockAdjustmentRequest $request): JsonResponse
    {
        $adjustment = $this->inventoryService->createAdjustment([
            ...$request->validated(),
            'created_by' => $request->user()?->id,
        ]);

        return $this->created([
            'id' => $adjustment->id,
            'invoice_no' => $adjustment->invoice_no,
            'type' => $adjustment->type,
        ], 'Stock adjustment applied.');
    }
}
