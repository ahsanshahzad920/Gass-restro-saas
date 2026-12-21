<?php

declare(strict_types=1);

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Filament\Restaurant\Pages\Kds;
use App\Filament\Restaurant\Pages\Pos;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Register;
use App\Support\Settings\TenantSettings;
use Livewire\Livewire;

/*
 * Paying an order must never advance its kitchen/fulfilment status: the ticket stays on the KDS
 * until the kitchen bumps it. (A bug used to march a paid order all the way to Completed, so it
 * vanished from the kitchen board before anything was cooked.)
 */

/** A POS kitchen order of the given type, New, with one item on the grill, priced at $20. */
function payableOrder(Branch $branch, OrderType $type): Order
{
    $order = Order::factory()->create([
        'branch_id' => $branch->id, 'channel' => OrderChannel::Pos, 'type' => $type,
        'status' => OrderStatus::New, 'payment_status' => PaymentStatus::Pending,
        'subtotal_minor' => 2000, 'total_minor' => 2000, 'placed_at' => now(),
    ]);
    OrderItem::factory()->create(['order_id' => $order->id, 'kitchen_station' => 'grill', 'kitchen_status' => 'new']);

    return $order->refresh();
}

dataset('order types', [
    'dine-in' => [OrderType::DineIn],
    'pickup' => [OrderType::Pickup],
    'delivery' => [OrderType::Delivery],
]);

it('paying in full records the payment but does not complete the order or clear the KDS ticket', function (OrderType $type): void {
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    app(TenantSettings::class)->set('pos.require_pin', false, $branch); // auth user serves
    $register = Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);

    $order = payableOrder($branch, $type);

    Livewire::test(Pos::class)
        ->set('registerId', $register->id)
        ->set('orderId', $order->id)
        ->set('payMethod', 'cash')
        ->set('payAmount', '20.00')
        ->call('pay')
        ->assertHasNoErrors();

    $order->refresh();

    // Paid, but still live in the kitchen.
    expect($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and($order->status)->not->toBe(OrderStatus::Completed)
        ->and($order->completed_at)->toBeNull();

    $onKds = Livewire::test(Kds::class)->set('branch', $branch->id)->set('tab', 'active')->instance()->orders()->modelKeys();
    expect($onKds)->toContain($order->id);
})->with('order types');

it('the kitchen bump is what completes the order and frees the table', function (): void {
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    app(TenantSettings::class)->set('pos.require_pin', false, $branch);
    $register = Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);

    $order = payableOrder($branch, OrderType::Pickup);

    // Pay first — still not completed.
    Livewire::test(Pos::class)->set('registerId', $register->id)->set('orderId', $order->id)
        ->set('payMethod', 'cash')->set('payAmount', '20.00')->call('pay');
    expect($order->fresh()->status)->not->toBe(OrderStatus::Completed);

    // Kitchen bumps it through to done.
    $c = Livewire::test(Kds::class)->set('branch', $branch->id);
    $c->call('startAll', $order->id)->call('bump', $order->id)->call('bump', $order->id);

    expect($order->fresh()->status)->toBe(OrderStatus::Completed);
});
