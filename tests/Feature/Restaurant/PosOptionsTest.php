<?php

declare(strict_types=1);

use App\Filament\Restaurant\Pages\Pos;
use App\Models\Addon;
use App\Models\AddonGroup;
use App\Models\Branch;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Register;
use App\Support\Settings\TenantSettings;
use Livewire\Livewire;

/*
 * #15 The options modal gains a quantity, an item note and a live price, and says "Choose a spice
 * level" rather than "Choose 1 to 1 for Spice level.".
 */

function optionsFixture(): array
{
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    app(TenantSettings::class)->set('pos.require_pin', false, $branch);
    Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);
    $category = MenuCategory::query()->create(['name' => ['en' => 'Mains'], 'is_active' => true]);
    $menu = Menu::query()->create(['name' => ['en' => 'All day']]);
    $menu->categories()->sync([$category->id]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Curry'], 'price_minor' => 2000, 'is_active' => true]);
    $group = AddonGroup::query()->create(['name' => ['en' => 'Spice level'], 'min_select' => 1, 'max_select' => 1]);
    $hot = Addon::query()->create(['addon_group_id' => $group->id, 'name' => ['en' => 'Hot'], 'price_minor' => 500, 'is_active' => true]);
    $dish->addonGroups()->attach($group->id);

    return [$dish, $group, $hot];
}

it('shows friendly validation copy and clears it once a choice is made', function (): void {
    [$dish, $group, $hot] = optionsFixture();

    $c = Livewire::test(Pos::class)->set('orderType', 'pickup')->call('add', $dish->id)
        ->call('confirmItem')->assertHasErrors('editingAddons');

    expect(collect($c->errors()->get('editingAddons'))->first())->toBe('Choose a spice level.');

    $c->set('editingAddons', ['g'.$group->id => $hot->id])->call('confirmItem')->assertHasNoErrors();
})->group('browser');

it('carries quantity and note into the cart', function (): void {
    [$dish, $group, $hot] = optionsFixture();

    Livewire::test(Pos::class)->set('orderType', 'pickup')->call('add', $dish->id)
        ->set('editingAddons', ['g'.$group->id => $hot->id])
        ->set('editingQuantity', 3)
        ->set('editingNote', 'no coriander')
        ->call('confirmItem')
        ->assertSet('cart.0.quantity', 3)
        ->assertSet('cart.0.unit', 2500)
        ->assertSet('cart.0.notes', 'no coriander');
})->group('browser');

it('computes the live add-button price (unit x quantity)', function (): void {
    [$dish, $group, $hot] = optionsFixture();

    $c = Livewire::test(Pos::class)->set('orderType', 'pickup')->call('add', $dish->id)
        ->set('editingAddons', ['g'.$group->id => $hot->id])
        ->set('editingQuantity', 3);

    expect($c->instance()->editingPrice())->toBe(7500); // (2000 + 500) × 3
})->group('browser');
