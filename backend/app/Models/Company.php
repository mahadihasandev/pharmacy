<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'name',
    'business_type',
    'code',
    'short_name',
    'phone',
    'email',
    'address',
    'vat_no',
    'bin_no',
    'tin_no',
    'currency_symbol',
    'sale_note',
])]
class Company extends Model {}
