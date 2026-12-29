<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BalanceType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'balance_type'])]
class AccountGroup extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['balance_type' => BalanceType::class];
    }

    public function controls(): HasMany
    {
        return $this->hasMany(AccountControl::class);
    }
}
