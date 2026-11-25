<?php

declare(strict_types=1);

namespace App\Enums;

enum TemplateCategory: string
{
    case SeafoodGrill = 'seafood_grill';
    case Desi = 'desi';
    case Desserts = 'desserts';
    case Bakery = 'bakery';
    case Cafe = 'cafe';
    case FastFood = 'fast_food';
}
