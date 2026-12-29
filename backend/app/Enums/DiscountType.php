<?php

declare(strict_types=1);

namespace App\Enums;

enum DiscountType: string
{
    case Flat = 'flat';
    case Percent = 'percent';

    public function compute(float $base, float $value): float
    {
        if ($value <= 0 || $base <= 0) {
            return 0.0;
        }

        return $this === self::Percent
            ? round(min($base, ($base * $value) / 100), 2)
            : round(min($base, $value), 2);
    }
}
