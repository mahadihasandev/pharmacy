<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'product_id',
    'supplier_id',
    'batch_no',
    'mfg_date',
    'expiry_date',
    'purchased_small_qty',
    'bonus_small_qty',
    'sold_small_qty',
    'returned_small_qty',
    'remaining_small_qty',
    'remaining_bonus_small_qty',
    'unit_cost',
])]
class ProductBatch extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mfg_date' => 'date',
            'expiry_date' => 'date',
            'unit_cost' => 'decimal:2',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'supplier_id');
    }
}
