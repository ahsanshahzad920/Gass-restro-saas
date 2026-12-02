<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\PromotionResource\ManagePromotions;
use BackedEnum;
use UnitEnum;

class PromotionResource extends CouponKindResource
{
    protected static string $kind = 'promotion';

    protected static ?string $slug = 'promotions';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-megaphone';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Marketing';

    protected static ?int $navigationSort = 40;

    public static function getModelLabel(): string
    {
        return __('promotion');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Promotions');
    }

    public static function getPages(): array
    {
        return ['index' => ManagePromotions::route('/')];
    }
}
