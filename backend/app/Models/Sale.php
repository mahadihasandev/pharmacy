<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiscountType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id',
    'customer_id',
    'payment_account_id',
    'sale_channel',
    'invoice_no',
    'date',
    'gross_amount',
    'discount_type',
    'discount_value',
    'discount_amount',
    'spl_discount_type',
    'spl_discount_value',
    'spl_discount_amount',
    'total_vat',
    'grand_total',
    'total_cost',
    'paid_amount',
    'received_amount',
    'change_amount',
    'due_amount',
    'print_without_discount',
    'note',
    'created_by',
])]
class Sale extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'discount_type' => DiscountType::class,
            'spl_discount_type' => DiscountType::class,
            'gross_amount' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'spl_discount_value' => 'decimal:2',
            'spl_discount_amount' => 'decimal:2',
            'total_vat' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'total_cost' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'received_amount' => 'decimal:2',
            'change_amount' => 'decimal:2',
            'due_amount' => 'decimal:2',
            'print_without_discount' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'customer_id');
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payment_account_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }
}
