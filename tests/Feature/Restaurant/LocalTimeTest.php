<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Support\Branches\LocalTime;
use Carbon\CarbonImmutable;
use Filament\Support\Facades\FilamentTimezone;

it('shows back-office times in the restaurant timezone, not UTC', function (): void {
    $tenant = restaurant();
    tenancy()->initialize($tenant);
    Branch::query()->update(['timezone' => 'Australia/Melbourne']);
    app()->forgetScopedInstances();

    $placed = CarbonImmutable::parse('2026-12-07 21:10:40', 'UTC');
    expect(LocalTime::zone())->toBe('Australia/Melbourne')
        ->and(LocalTime::of($placed)?->format('Y-m-d H:i'))->toBe('2026-12-08 08:10');

    (new App\Http\Middleware\RestaurantTimezone)->handle(request(), fn () => response(''));
    expect(FilamentTimezone::get())->toBe('Australia/Melbourne');
});
