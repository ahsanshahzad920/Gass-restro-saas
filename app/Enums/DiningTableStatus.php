<?php

declare(strict_types=1);

namespace App\Enums;

enum DiningTableStatus: string
{
    case Available = 'available';
    case Occupied = 'occupied';
    case Reserved = 'reserved';
    case OutOfService = 'out_of_service';
}
