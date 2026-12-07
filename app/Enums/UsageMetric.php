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
    case AiMessagesPerMonth = 'ai_messages_per_month';

    public function label(): string
    {
        return match ($this) {
            self::MenuItems => __('menu items'),
            self::OrdersPerMonth => __('online orders a month'),
            self::StaffSeats => __('staff accounts'),
            self::Branches => __('branches'),
            self::StorageMb => __('MB of photo storage'),
            self::AiMessagesPerMonth => __('AI assistant messages a month'),
        };
    }
}
