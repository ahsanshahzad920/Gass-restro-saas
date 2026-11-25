<?php

declare(strict_types=1);

namespace App\Enums;

enum DeliveryZoneType: string
{
    case Radius = 'radius';
    case Polygon = 'polygon';
}
