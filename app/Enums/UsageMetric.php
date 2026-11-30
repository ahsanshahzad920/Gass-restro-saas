<?php

declare(strict_types=1);

namespace App\Enums;

enum UsageMetric: string
{
    case MenuItems = 'menu_items';
    case OrdersPerMonth = 'orders_per_month';
    case StaffSeats = 'staff_seats';
    case Branches = 'branches';
    case StorageMb = 'storage_mb';
}
