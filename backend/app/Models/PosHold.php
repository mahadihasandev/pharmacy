<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['company_id', 'user_id', 'customer_id', 'reference', 'cart_payload'])]
class PosHold extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['cart_payload' => 'array'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'customer_id');
    }
}
