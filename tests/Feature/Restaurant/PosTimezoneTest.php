<?php

declare(strict_types=1);

use App\Filament\Restaurant\Pages\Pos;
use App\Models\Branch;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Register;
use App\Support\Branches\LocalTime;
use App\Support\Settings\TenantSettings;
use Livewire\Livewire;

/*
 * Times are stored in UTC and must be shown in the branch timezone. A held order used to label
 * itself with now()->format('H:i') (UTC) — "Held at 16:09" while every other time read 03:09.
 */

it('a held order records the time in the branch timezone, not UTC', function (): void {
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    $branch->forceFill(['timezone' => 'Australia/Melbourne'])->save();
    app(TenantSettings::class)->set('pos.require_pin', false, $branch);
    Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);

    $category = MenuCategory::query()->create(['name' => ['en' => 'Mains'], 'is_active' => true]);
    $menu = Menu::query()->create(['name' => ['en' => 'All day']]);
    $menu->categories()->sync([$category->id]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof'], 'price_minor' => 2000, 'is_active' => true]);

    // Melbourne is +10/+11, so its H:i never matches UTC's: the label must be the branch time.
    $utc = now()->format('H:i');
    $local = LocalTime::now()->format('H:i');

    $c = Livewire::test(Pos::class)->set('orderType', 'pickup')->call('add', $dish->id)->call('hold');
    $held = $c->instance()->held();

    expect($held)->toHaveCount(1)
        ->and(reset($held)['at'])->toBe($local)
        ->and(reset($held)['at'])->not->toBe($utc);
})->group('browser');
