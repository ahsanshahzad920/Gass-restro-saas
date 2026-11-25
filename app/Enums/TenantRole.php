<?php

declare(strict_types=1);

namespace App\Enums;

enum TenantRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Kitchen = 'kitchen';
    case Cashier = 'cashier';
    case Waiter = 'waiter';
}
