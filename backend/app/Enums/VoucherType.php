<?php

declare(strict_types=1);

namespace App\Enums;

enum VoucherType: string
{
    case Payment = 'payment';
    case OtherPayment = 'other_payment';
    case Receive = 'receive';
    case OtherReceive = 'other_receive';
    case Contra = 'contra';
    case Journal = 'journal';
    case Purchase = 'purchase';
    case Sale = 'sale';
    case SaleReturn = 'sale_return';
    case Collection = 'collection';
    case SupplierPayment = 'supplier_payment';
}
