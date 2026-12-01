<?php

declare(strict_types=1);

use App\Filament\Restaurant\Pages\GiftCardAnalytics;
use App\Filament\Restaurant\Pages\InventoryOverview;
use App\Support\Growth\GiftCards;
use Livewire\Livewire;

it('Analytics: owner opens inventory overview and gift card analytics, others get 404', function (): void {
    $other = withAllModules(restaurant('second-place'));
    $tenant = withAllModules(restaurant());
    moduleSmoke($tenant, $other, ['inventory-overview', 'gift-card-analytics']);

    inPanel($tenant);
    app(GiftCards::class)->issue(5000);
    Livewire::test(GiftCardAnalytics::class)->assertSee(__('Outstanding balance (liability)'));
    Livewire::test(InventoryOverview::class)->set('preset', 'this_year')->assertSee(__('Inventory value'));
});
