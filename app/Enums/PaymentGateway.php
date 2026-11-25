<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentGateway: string
{
    case Stripe = 'stripe';
    case PayPal = 'paypal';
    case JazzCash = 'jazzcash';
    case Easypaisa = 'easypaisa';
    case Razorpay = 'razorpay';
    case CashOnDelivery = 'cod';
    case Offline = 'offline';
}
