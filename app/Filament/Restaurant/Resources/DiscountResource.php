<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\DiscountResource\ManageDiscounts;
use BackedEnum;
use UnitEnum;

class DiscountResource extends CouponKindResource
{
    protected static string $kind = 'manual';

    protected static ?string $slug = 'discounts';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-badge-percent';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Marketing';

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('discount');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Discounts');
    }

    public static function getPages(): array
    {
        return ['index' => ManageDiscounts::route('/')];
    }
}
