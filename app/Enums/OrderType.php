<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderType: string
{
    case Delivery = 'delivery';
    case Pickup = 'pickup';
    case DineIn = 'dine_in';
    case Collection = 'collection';

    public function label(): string
    {
        return match ($this) {
            self::Delivery => __('Delivery'),
            self::Pickup => __('Pickup'),
            self::DineIn => __('Dine in'),
            self::Collection => __('Collection'),
        };
    }
}
