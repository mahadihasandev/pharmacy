<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\DbSearch;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id',
    'supplier_id',
    'category_id',
    'generic_id',
    'product_type_id',
    'big_unit_id',
    'small_unit_id',
    'pack_conversion',
    'name',
    'code',
    'barcode',
    'rack_no',
    'unit_price',
    'mrp',
    'small_price',
    'discount_percent',
    'alert_quantity',
    'auto_order_quantity',
    'stock_small_qty',
    'bonus_small_qty',
    'description',
    'is_active',
    'is_pinned_pos',
])]
class Product extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pack_conversion' => 'integer',
            'unit_price' => 'decimal:2',
            'mrp' => 'decimal:2',
            'small_price' => 'decimal:4',
            'discount_percent' => 'decimal:2',
            'alert_quantity' => 'integer',
            'auto_order_quantity' => 'integer',
            'stock_small_qty' => 'integer',
            'bonus_small_qty' => 'integer',
            'is_active' => 'boolean',
            'is_pinned_pos' => 'boolean',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'supplier_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function generic(): BelongsTo
    {
        return $this->belongsTo(Generic::class);
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function bigUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'big_unit_id');
    }

    public function smallUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'small_unit_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ProductBatch::class);
    }

    public function toSmallUnits(int $bigQty, int $smallQty): int
    {
        return ($bigQty * max(1, $this->pack_conversion)) + $smallQty;
    }

    public function bigStockFloat(): float
    {
        return round($this->stock_small_qty / max(1, $this->pack_conversion), 2);
    }

    public function isLowStock(): bool
    {
        return $this->bigStockFloat() <= $this->alert_quantity;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when(
                filled($filters['search'] ?? null),
                function (Builder $q) use ($filters): void {
                    $op = DbSearch::likeOperator();
                    $like = '%'.trim((string) $filters['search']).'%';
                    $q->where(function (Builder $nested) use ($op, $like): void {
                        $nested->where('name', $op, $like)
                            ->orWhere('code', $op, $like)
                            ->orWhere('barcode', $op, $like)
                            ->orWhere('rack_no', $op, $like);
                    });
                },
            )
            ->when(filled($filters['supplier_id'] ?? null), fn (Builder $q) => $q->where('supplier_id', (int) $filters['supplier_id']))
            ->when(filled($filters['category_id'] ?? null), fn (Builder $q) => $q->where('category_id', (int) $filters['category_id']))
            ->when(filled($filters['product_type_id'] ?? null), fn (Builder $q) => $q->where('product_type_id', (int) $filters['product_type_id']))
            ->when(
                ($filters['active_only'] ?? false) === true || ($filters['active_only'] ?? '') === '1',
                fn (Builder $q) => $q->where('is_active', true),
            )
            ->when(
                ($filters['stock_status'] ?? '') === 'in_stock',
                fn (Builder $q) => $q->where('stock_small_qty', '>', 0),
            )
            ->when(
                ($filters['stock_status'] ?? '') === 'zero_stock',
                fn (Builder $q) => $q->where('stock_small_qty', '<=', 0),
            )
            ->when(
                ($filters['stock_status'] ?? '') === 'low_stock',
                fn (Builder $q) => $q->whereRaw('stock_small_qty <= (alert_quantity * pack_conversion)'),
            );
    }
}
