<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MovementType;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentItem;
use App\Models\StockMovement;
use App\Support\ErpCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InventoryService
{
    public function addBatchStock(
        Product $product,
        int $supplierId,
        string $batchNo,
        ?string $expiryDate,
        int $paidSmallQty,
        int $bonusSmallQty,
        float $unitCost,
        MovementType $movementType,
        string $invoiceNo,
        string $date,
    ): ProductBatch {
        /** @var Product $locked */
        $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

        $batch = ProductBatch::query()->create([
            'company_id' => 1,
            'product_id' => $locked->id,
            'supplier_id' => $supplierId,
            'batch_no' => strtoupper(trim($batchNo)),
            'expiry_date' => $expiryDate,
            'purchased_small_qty' => $paidSmallQty,
            'bonus_small_qty' => $bonusSmallQty,
            'remaining_small_qty' => $paidSmallQty + $bonusSmallQty,
            'remaining_bonus_small_qty' => $bonusSmallQty,
            'unit_cost' => $unitCost,
        ]);

        $newStock = $locked->stock_small_qty + $paidSmallQty + $bonusSmallQty;
        $locked->update([
            'stock_small_qty' => $newStock,
            'bonus_small_qty' => $locked->bonus_small_qty + $bonusSmallQty,
            'unit_price' => $unitCost > 0 ? $unitCost : $locked->unit_price,
        ]);

        StockMovement::query()->create([
            'company_id' => 1,
            'product_id' => $locked->id,
            'batch_id' => $batch->id,
            'date' => $date,
            'movement_type' => $movementType,
            'invoice_no' => $invoiceNo,
            'paid_in_small_qty' => $paidSmallQty,
            'bonus_in_small_qty' => $bonusSmallQty,
            'valuation_rate' => $unitCost,
            'balance_small_qty' => $newStock,
        ]);

        Cache::forget(DashboardService::CACHE_KEY);
        ErpCache::bump('inventory', 'catalog', 'reports');

        return $batch;
    }

    public function deductStockFefo(
        Product $product,
        int $smallQty,
        MovementType $movementType,
        string $invoiceNo,
        string $date,
    ): void {
        if ($smallQty <= 0) {
            return;
        }

        /** @var Product $locked */
        $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

        if ($locked->stock_small_qty < $smallQty) {
            throw ValidationException::withMessages([
                'stock' => ["Insufficient stock for {$locked->name}. Available: {$locked->bigStockFloat()} big units."],
            ]);
        }

        $remainingToDeduct = $smallQty;
        $batches = ProductBatch::query()
            ->where('product_id', $locked->id)
            ->where('remaining_small_qty', '>', 0)
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END, expiry_date ASC')
            ->lockForUpdate()
            ->get();

        foreach ($batches as $batch) {
            if ($remainingToDeduct <= 0) {
                break;
            }
            $take = min($remainingToDeduct, $batch->remaining_small_qty);
            $nextRemaining = $batch->remaining_small_qty - $take;
            $batch->update([
                'sold_small_qty' => $batch->sold_small_qty + $take,
                'remaining_small_qty' => $nextRemaining,
                'remaining_bonus_small_qty' => min($batch->remaining_bonus_small_qty, $nextRemaining),
            ]);
            $remainingToDeduct -= $take;
        }

        $newStock = $locked->stock_small_qty - $smallQty;
        $locked->update(['stock_small_qty' => $newStock]);

        StockMovement::query()->create([
            'company_id' => 1,
            'product_id' => $locked->id,
            'date' => $date,
            'movement_type' => $movementType,
            'invoice_no' => $invoiceNo,
            'out_small_qty' => $smallQty,
            'valuation_rate' => $locked->unit_price,
            'balance_small_qty' => $newStock,
        ]);

        Cache::forget(DashboardService::CACHE_KEY);
        ErpCache::bump('inventory', 'catalog', 'reports');
    }

    /**
     * @param  array{date: string, note?: string|null, created_by?: int|null, items: array<int, array<string, mixed>>}  $payload
     */
    public function createAdjustment(array $payload): StockAdjustment
    {
        return DB::transaction(function () use ($payload): StockAdjustment {
            $invoiceNo = 'ADJ-'.now()->format('ymd').'-'.strtoupper(substr(uniqid(), -4));
            $directions = array_unique(array_column($payload['items'], 'direction'));
            $type = count($directions) === 1 ? (string) $directions[0] : 'mixed';

            $adjustment = StockAdjustment::query()->create([
                'company_id' => 1,
                'invoice_no' => $invoiceNo,
                'date' => $payload['date'],
                'type' => $type,
                'note' => $payload['note'] ?? null,
                'created_by' => $payload['created_by'] ?? null,
            ]);

            foreach ($payload['items'] as $item) {
                $product = Product::query()->findOrFail((int) $item['product_id']);
                $bigQty = (int) ($item['big_qty'] ?? 0);
                $smallQty = (int) ($item['small_qty'] ?? 0);
                $totalSmall = $product->toSmallUnits($bigQty, $smallQty);

                if ($totalSmall <= 0) {
                    throw ValidationException::withMessages(['items' => ['Adjustment quantity must be greater than zero.']]);
                }

                $price = (float) ($item['price'] ?? $product->unit_price);
                $subtotal = round(($totalSmall / max(1, $product->pack_conversion)) * $price, 2);

                StockAdjustmentItem::query()->create([
                    'stock_adjustment_id' => $adjustment->id,
                    'product_id' => $product->id,
                    'direction' => $item['direction'],
                    'batch_no' => $item['batch_no'] ?? null,
                    'mfg_date' => $item['mfg_date'] ?? null,
                    'expiry_date' => $item['expiry_date'] ?? null,
                    'big_qty' => $bigQty,
                    'small_qty' => $smallQty,
                    'price' => $price,
                    'subtotal' => $subtotal,
                    'remarks' => $item['remarks'] ?? null,
                ]);

                if ($item['direction'] === 'in') {
                    $this->addBatchStock(
                        product: $product,
                        supplierId: $product->supplier_id,
                        batchNo: (string) ($item['batch_no'] ?: 'ADJ-'.now()->format('ym')),
                        expiryDate: $item['expiry_date'] ?? now()->addYear()->toDateString(),
                        paidSmallQty: $totalSmall,
                        bonusSmallQty: 0,
                        unitCost: $price,
                        movementType: MovementType::AdjustmentIn,
                        invoiceNo: $invoiceNo,
                        date: $payload['date'],
                    );
                } else {
                    $this->deductStockFefo(
                        product: $product,
                        smallQty: $totalSmall,
                        movementType: MovementType::AdjustmentOut,
                        invoiceNo: $invoiceNo,
                        date: $payload['date'],
                    );
                }
            }

            return $adjustment->load('items.product:id,name,code');
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function expiryReport(int $daysThreshold = 90): array
    {
        $cutoff = now()->addDays($daysThreshold)->toDateString();

        return ProductBatch::query()
            ->with(['product:id,name,code,pack_conversion', 'supplier:id,name'])
            ->where('remaining_small_qty', '>', 0)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', $cutoff)
            ->orderBy('expiry_date')
            ->get()
            ->map(function (ProductBatch $batch): array {
                $isExpired = $batch->expiry_date !== null && $batch->expiry_date->isPast();

                return [
                    'id' => $batch->id,
                    'product_id' => $batch->product_id,
                    'product_name' => $batch->product->name,
                    'product_code' => $batch->product->code,
                    'supplier_name' => $batch->supplier->name,
                    'batch_no' => $batch->batch_no,
                    'expiry_date' => $batch->expiry_date?->toDateString(),
                    'remaining_big_qty' => round($batch->remaining_small_qty / max(1, $batch->product->pack_conversion), 2),
                    'remaining_small_qty' => $batch->remaining_small_qty,
                    'status' => $isExpired ? 'expired' : 'expiring_soon',
                ];
            })
            ->all();
    }
}
