<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Filament\Restaurant\Pages\Pos;
use App\Models\Branch;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Register;
use App\Support\Settings\TenantSettings;
use App\Actions\Pos\RegisterSessions;
use Livewire\Livewire;

/*
 * #16 "Pay & Fire" fires the order to the kitchen and opens the payment window in one step, but it
 * used to also raise a "sent to the kitchen" toast that read as if the order were done while payment
 * was still open. The fire stays; the stray toast is gone and the pay window is the feedback.
 */

function payFireFixture(): array
{
    $tenant = withAllModules(restaurant());
    $owner = inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    app(TenantSettings::class)->set('pos.require_pin', false, $branch);
    $register = Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);
    app(RegisterSessions::class)->open($register, 0, $owner);
    $category = MenuCategory::query()->create(['name' => ['en' => 'Mains'], 'is_active' => true]);
    $menu = Menu::query()->create(['name' => ['en' => 'All day']]);
    $menu->categories()->sync([$category->id]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof'], 'price_minor' => 2000, 'is_active' => true]);

    return [$register, $dish];
}

it('Pay & Fire fires the order and opens the pay window without a stray "sent" toast', function (): void {
    [$register, $dish] = payFireFixture();

    Livewire::test(Pos::class)->set('registerId', $register->id)->set('orderType', 'pickup')->call('add', $dish->id)->call('startPayment')
        ->assertNotNotified(__('Order #:n sent to the kitchen', ['n' => 1]))
        ->assertDispatched('open-pos-modal');

    // The order really was fired to the kitchen (it exists and has items).
    $order = Order::query()->latest('id')->first();
    expect($order)->not->toBeNull()
        ->and($order->status)->not->toBe(OrderStatus::Completed)
        ->and($order->items()->count())->toBe(1);
})->group('browser');

it('the explicit Send button still confirms with a toast', function (): void {
    [$register, $dish] = payFireFixture();

    Livewire::test(Pos::class)->set('registerId', $register->id)->set('orderType', 'pickup')->call('add', $dish->id)->call('send')
        ->assertNotified();
})->group('browser');
