<?php

declare(strict_types=1);

namespace App\Enums;

enum ReasonType: string
{
    case Cancel = 'cancel';
    case Refund = 'refund';
    case Void = 'void';
    case DiscountOverride = 'discount_override';
    case CashMovement = 'cash_movement';
    case StockAdjustment = 'stock_adjustment';
}
