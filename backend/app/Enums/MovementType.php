<?php

declare(strict_types=1);

namespace App\Enums;

enum MovementType: string
{
    case Opening = 'opening';
    case Purchase = 'purchase';
    case InstantPurchase = 'instant_purchase';
    case PurchaseReturn = 'purchase_return';
    case Sale = 'sale';
    case PosSale = 'pos_sale';
    case SaleReturn = 'sale_return';
    case AdjustmentIn = 'adjustment_in';
    case AdjustmentOut = 'adjustment_out';
}
