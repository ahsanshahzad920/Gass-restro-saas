<?php

declare(strict_types=1);

use App\Actions\Orders\TakePayment;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\LoyaltyProgram;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Growth\Loyalty;

/** A $100 completed Pos order by a loyalty customer, with a $100 cash payment and points earned. */
function loyaltyOrder(): array
{
    $tenant = withAllModules(restaurant());
    $owner = inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    LoyaltyProgram::query()->create(['name' => 'Rewards', 'points_per_unit' => 1, 'is_active' => true]);
    $customer = Customer::factory()->create();

    $order = Order::factory()->create([
        'branch_id' => $branch->id, 'customer_id' => $customer->id, 'channel' => OrderChannel::Pos,
        'type' => OrderType::Pickup, 'status' => OrderStatus::Completed, 'payment_status' => PaymentStatus::Paid,
        'subtotal_minor' => 10000, 'total_minor' => 10000, 'tip_minor' => 0, 'completed_at' => now(),
    ]);
    OrderItem::factory()->create(['order_id' => $order->id, 'kitchen_station' => 'grill', 'kitchen_status' => 'ready']);

    $payment = app(TakePayment::class)->pay($order, 'cash', 10000, 10000, by: $owner);
    app(Loyalty::class)->earn($order->refresh());

    return [$customer, $order->refresh(), $payment];
}

it('earns points by the program rule ($1 = 1 point here)', function (): void {
    [$customer] = loyaltyOrder();
    expect((int) $customer->fresh()->points_balance)->toBe(100);
});

it('reverses loyalty points in proportion to the refund', function (): void {
    [$customer, $order] = loyaltyOrder();

    // Refund $40 of $100 -> take back 40 points.
    $order->forceFill(['refunded_minor' => 4000])->save();
    app(Loyalty::class)->syncRefund($order->fresh());
    expect((int) $customer->fresh()->points_balance)->toBe(60);

    // Refund the remaining $60 -> balance back to 0 (idempotent, cumulative).
    $order->forceFill(['refunded_minor' => 10000])->save();
    app(Loyalty::class)->syncRefund($order->fresh());
    expect((int) $customer->fresh()->points_balance)->toBe(0);

    // Re-running changes nothing.
    app(Loyalty::class)->syncRefund($order->fresh());
    expect((int) $customer->fresh()->points_balance)->toBe(0);
});

it('a refund moves the order to Partially refunded, then Refunded', function (): void {
    [, $order, $payment] = loyaltyOrder();

    app(TakePayment::class)->refund($payment, 4000, 'customer changed their mind');
    expect($order->fresh()->payment_status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and($order->fresh()->refunded_minor)->toBe(4000);

    app(TakePayment::class)->refund($payment->fresh(), 6000, 'the rest');
    expect($order->fresh()->payment_status)->toBe(PaymentStatus::Refunded);
});
