<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Product */
final class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $conversion = max(1, $this->pack_conversion);
        $bigWhole = intdiv($this->stock_small_qty, $conversion);
        $smallRem = $this->stock_small_qty % $conversion;

        return [
            'id' => $this->id,
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier', fn (): array => [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
            ]),
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn (): ?array => $this->category ? [
                'id' => $this->category->id,
                'name' => $this->category->name,
            ] : null),
            'generic_id' => $this->generic_id,
            'generic' => $this->whenLoaded('generic', fn (): array => [
                'id' => $this->generic->id,
                'name' => $this->generic->name,
            ]),
            'product_type_id' => $this->product_type_id,
            'product_type' => $this->whenLoaded('productType', fn (): array => [
                'id' => $this->productType->id,
                'name' => $this->productType->name,
            ]),
            'big_unit_id' => $this->big_unit_id,
            'big_unit' => $this->whenLoaded('bigUnit', fn (): array => [
                'id' => $this->bigUnit->id,
                'name' => $this->bigUnit->name,
            ]),
            'small_unit_id' => $this->small_unit_id,
            'small_unit' => $this->whenLoaded('smallUnit', fn (): array => [
                'id' => $this->smallUnit->id,
                'name' => $this->smallUnit->name,
            ]),
            'pack_conversion' => $conversion,
            'name' => $this->name,
            'code' => $this->code,
            'barcode' => $this->barcode,
            'rack_no' => $this->rack_no,
            'unit_price' => (float) $this->unit_price,
            'mrp' => (float) $this->mrp,
            'small_price' => (float) $this->small_price,
            'discount_percent' => (float) $this->discount_percent,
            'alert_quantity' => $this->alert_quantity,
            'auto_order_quantity' => $this->auto_order_quantity,
            'stock_small_qty' => $this->stock_small_qty,
            'bonus_small_qty' => $this->bonus_small_qty,
            'big_stock_whole' => $bigWhole,
            'small_stock_rem' => $smallRem,
            'big_stock_float' => $this->bigStockFloat(),
            'mrp_stock_value' => round(($this->stock_small_qty / $conversion) * (float) $this->mrp, 2),
            'is_low_stock' => $this->isLowStock(),
            'is_active' => $this->is_active,
            'is_pinned_pos' => $this->is_pinned_pos,
            'description' => $this->description,
        ];
    }
}
