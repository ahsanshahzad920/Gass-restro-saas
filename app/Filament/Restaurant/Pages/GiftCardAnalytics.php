<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Filament\Restaurant\Dashboard\DashboardPage;
use App\Filament\Restaurant\RestaurantResource;
use App\Support\Dashboard\GiftCardWidgets;
use BackedEnum;
use UnitEnum;

class GiftCardAnalytics extends DashboardPage
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-chart-pie';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Marketing';

    protected static ?int $navigationSort = 140;

    protected static ?string $slug = 'gift-card-analytics';

    public string $preset = 'last_30';

    public static function dashboardKey(): string
    {
        return 'giftcards';
    }

    public static function widgets(): array
    {
        return GiftCardWidgets::all();
    }

    public static function getNavigationLabel(): string
    {
        return __('Analytics');
    }

    public function getTitle(): string
    {
        return __('Analytics');
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('growth') && (auth()->user()?->can('giftcards.viewAny') ?? false);
    }
}
