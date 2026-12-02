<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Filament\Restaurant\Dashboard\DashboardPage;
use App\Filament\Restaurant\RestaurantResource;
use App\Support\Dashboard\InventoryWidgets;
use BackedEnum;
use UnitEnum;

class InventoryOverview extends DashboardPage
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-warehouse';

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'inventory-overview';

    public string $preset = 'last_30';

    public static function dashboardKey(): string
    {
        return 'inventory';
    }

    public static function widgets(): array
    {
        return InventoryWidgets::all();
    }

    public static function getNavigationLabel(): string
    {
        return __('Overview');
    }

    public function getTitle(): string
    {
        return __('Overview');
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('inventory') && (auth()->user()?->can('ingredients.viewAny') ?? false);
    }
}
