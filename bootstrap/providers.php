<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\Filament\PlatformPanelProvider;
use App\Providers\Filament\RestaurantPanelProvider;
use App\Providers\Filament\StyleguidePanelProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\RateLimitServiceProvider;
use App\Providers\TenancyServiceProvider;

return [
    AppServiceProvider::class,
    PlatformPanelProvider::class,
    RestaurantPanelProvider::class,
    StyleguidePanelProvider::class,
    FortifyServiceProvider::class,
    RateLimitServiceProvider::class,
    TenancyServiceProvider::class,
];
