<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Filament\Restaurant\Dashboard\DashboardPage;
use App\Support\Dashboard\HubWidgets;
use App\Support\Dashboard\RestaurantOverview;
use BackedEnum;
use UnitEnum;

/** The restaurant's home: a dashboard each person arranges for themselves. */
class Hub extends DashboardPage
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-gauge';

    protected static string|UnitEnum|null $navigationGroup = 'Today';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'hub';

    /** "Soft Coral" overview toggles. */
    public string $revenueView = 'monthly';

    public string $posPeriod = 'daily';

    public string $ordersPeriod = 'daily';

    public function overview(): RestaurantOverview
    {
        $f = $this->filters();

        return new RestaurantOverview($f->branchIds, $f->from, $f->until);
    }

    public static function dashboardKey(): string
    {
        return 'hub';
    }

    public static function widgets(): array
    {
        return HubWidgets::all();
    }

    public static function getNavigationLabel(): string
    {
        return __('Hub');
    }

    public function getTitle(): string
    {
        return __('Hub');
    }

    public static function canAccess(): bool
    {
        // The restaurant's home: always open to staff with hub.view; each widget checks its own module.
        return auth()->user()?->can('hub.view') ?? false;
    }
}
