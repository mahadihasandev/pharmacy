<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'sale_id',
    'product_id',
    'big_qty',
    'small_qty',
    'unit_mrp',
    'unit_cost_snapshot',
    'line_discount',
    'vat_amount',
    'subtotal',
])]
class SaleItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_mrp' => 'decimal:2',
            'unit_cost_snapshot' => 'decimal:2',
            'line_discount' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
