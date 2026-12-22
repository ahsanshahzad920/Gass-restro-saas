<?php

declare(strict_types=1);

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Filament\Restaurant\Pages\Pos;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Reason;
use App\Models\Register;
use App\Actions\Pos\RegisterSessions;
use App\Enums\ReasonType;
use App\Support\Settings\TenantSettings;
use Livewire\Livewire;

/*
 * #12 A card payment keeps an optional terminal reference / last 4 with the payment (in meta, not the
 * deduped gateway_reference). #13 Recording a cash movement clears the reason too, not just the amount.
 */

function extrasFixture(): array
{
    $tenant = withAllModules(restaurant());
    $owner = inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    app(TenantSettings::class)->set('pos.require_pin', false, $branch);
    $register = Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);
    app(RegisterSessions::class)->open($register, 0, $owner);

    return [$branch, $register];
}

it('keeps the card reference with the payment', function (): void {
    [$branch, $register] = extrasFixture();
    $order = Order::factory()->create([
        'branch_id' => $branch->id, 'channel' => OrderChannel::Pos, 'type' => OrderType::Pickup,
        'status' => OrderStatus::Preparing, 'payment_status' => PaymentStatus::Pending,
        'subtotal_minor' => 2000, 'total_minor' => 2000, 'tip_minor' => 0,
    ]);
    OrderItem::factory()->create(['order_id' => $order->id, 'kitchen_status' => 'new', 'total_minor' => 2000, 'tax_minor' => 0]);

    Livewire::test(Pos::class)->set('registerId', $register->id)->set('orderId', $order->id)
        ->set('payMethod', 'card')->set('cardReference', '1234')->set('payAmount', '20.00')->call('pay');

    $payment = $order->payments()->where('method', 'card')->firstOrFail();
    expect($payment->meta['reference'] ?? null)->toBe('1234');
})->group('browser');

it('clears the reason after recording a cash movement', function (): void {
    [$branch, $register] = extrasFixture();
    $reason = Reason::query()->create(['type' => ReasonType::CashMovement, 'label' => ['en' => 'Supplier'], 'is_active' => true]);

    Livewire::test(Pos::class)->set('registerId', $register->id)
        ->set('cashType', 'out')->set('cashAmount', '5.00')->set('cashReason', $reason->id)->call('moveCash')
        ->assertSet('cashReason', null)
        ->assertSet('cashAmount', null);
})->group('browser');
