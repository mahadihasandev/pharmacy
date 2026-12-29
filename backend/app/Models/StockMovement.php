<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'product_id',
    'batch_id',
    'date',
    'movement_type',
    'invoice_no',
    'paid_in_small_qty',
    'bonus_in_small_qty',
    'out_small_qty',
    'valuation_rate',
    'balance_small_qty',
])]
class StockMovement extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'movement_type' => MovementType::class,
            'valuation_rate' => 'decimal:2',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
