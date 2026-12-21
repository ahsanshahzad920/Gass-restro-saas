<?php

declare(strict_types=1);

use App\Actions\Staff\PosPin;
use App\Filament\Restaurant\Pages\Pos;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\Register;
use App\Support\Settings\TenantSettings;
use Livewire\Livewire;

/*
 * The POS must render as a live Livewire component. A top-level `@if` in the page view once
 * made the component root a Livewire conditional block, so `wire:id` never landed on the real
 * root and every `wire:*` inside the POS (pickStaff, pay, send, hold, modals) silently did
 * nothing. These tests lock that down: the page markup, and the PIN-picker behaviour.
 */

function posOwnerBrowser(App\Models\Tenant $tenant)
{
    $browser = browser();
    $browser->post(central('login'), ['email' => $tenant->owner->email, 'password' => 'password']);
    $browser->post(central('two-factor-challenge'), ['code' => otp($tenant->owner)]);

    return $browser;
}

it('renders the POS as a live Livewire component (wire:id on the .pos root)', function (): void {
    $tenant = withAllModules(restaurant());
    $branch = $tenant->run(fn () => Branch::query()->firstOrFail());
    $tenant->run(fn () => Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']));

    $content = posOwnerBrowser($tenant)
        ->get(central('manage/'.$tenant->slug.'/pos'))
        ->assertOk()
        ->getContent();

    // The .pos element must itself be the Livewire root; otherwise wire:click is dead.
    expect($content)->toContain('class="pos');
    preg_match('/<div\b[^>]*class="pos\b[^>]*>/', $content, $m);
    expect($m)->not->toBeEmpty()
        ->and($m[0])->toContain('wire:id')
        ->and($content)->toContain('wire:snapshot');
})->group('browser');

/** A tenant whose POS requires a PIN and has a register, so the "Who is serving?" screen shows. */
function posPinFixture(): App\Models\Tenant
{
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    app(TenantSettings::class)->set('pos.require_pin', true, $branch);
    Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);

    return $tenant;
}

it('picking a staff member with a PIN shows the PIN pad', function (): void {
    $tenant = posPinFixture();
    $server = staffOf($tenant, 'waiter');
    $tenant->run(fn () => app(PosPin::class)->set(Membership::query()->where('user_id', $server->id)->firstOrFail(), '1234'));

    Livewire::test(Pos::class)
        ->assertSeeHtml('wire:click="pickStaff('.$server->id.')"')
        ->call('pickStaff', $server->id)
        ->assertSet('pinUserId', $server->id)
        ->assertSeeHtml('wire:model="pin"')          // the PIN pad is shown
        ->assertDontSee('Set a PIN for');
});

it('picking a staff member without a PIN explains how to set one, instead of doing nothing', function (): void {
    $tenant = posPinFixture();
    $server = staffOf($tenant, 'waiter'); // no PIN set

    Livewire::test(Pos::class)
        ->assertSeeHtml('wire:click="pickStaff('.$server->id.')"') // shown even without a PIN
        ->call('pickStaff', $server->id)
        ->assertSet('pinUserId', $server->id)
        ->assertDontSeeHtml('wire:model="pin"')      // no PIN pad
        ->assertSee('Set a PIN for')
        ->assertSee($server->name);
});

it('POS actions fire against the component (add to cart changes state)', function (): void {
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);
    $category = App\Models\MenuCategory::query()->create(['name' => ['en' => 'Mains'], 'is_active' => true]);
    $menu = App\Models\Menu::query()->create(['name' => ['en' => 'All day']]);
    $menu->categories()->sync([$category->id]);
    $dish = App\Models\MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof'], 'price_minor' => 2000, 'is_active' => true]);

    Livewire::test(Pos::class)
        ->call('add', $dish->id)
        ->assertSet('cart.0.item', $dish->id)
        ->call('add', $dish->id)
        ->assertSet('cart.0.quantity', 2);
});
