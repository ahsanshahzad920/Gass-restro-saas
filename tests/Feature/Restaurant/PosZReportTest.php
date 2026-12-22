<?php

declare(strict_types=1);

use App\Actions\Orders\TakePayment;
use App\Actions\Pos\RegisterSessions;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Register;

/*
 * #14 The X/Z report carries the full takings breakdown — tips, discounts, takings and refunds by
 * method, sales by order type — and the close can be counted by denomination.
 */

function zSession(): array
{
    $tenant = withAllModules(restaurant());
    $owner = inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    $register = Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);
    $session = app(RegisterSessions::class)->open($register, 10000, $owner);

    $order = Order::factory()->create([
        'branch_id' => $branch->id, 'pos_session_id' => $session->id, 'channel' => OrderChannel::Pos, 'type' => OrderType::Pickup,
        'status' => OrderStatus::Preparing, 'payment_status' => PaymentStatus::Pending,
        // total + discount = subtotal + tax + tip  ->  10300 + 200 = 10000 + 500
        'subtotal_minor' => 10000, 'discount_minor' => 200, 'tip_minor' => 500, 'total_minor' => 10300,
    ]);
    OrderItem::factory()->create(['order_id' => $order->id, 'kitchen_status' => 'new', 'total_minor' => 10000, 'tax_minor' => 0]);

    app(TakePayment::class)->pay($order, 'cash', 6000, 6000, by: $owner);
    $card = app(TakePayment::class)->pay($order, 'card', 4000, by: $owner);
    app(TakePayment::class)->refund($card, 1000, 'customer short-changed');

    return [$session, $owner];
}

it('reports tips, discounts, takings and refunds by method, and sales by type', function (): void {
    [$session] = zSession();
    $r = app(RegisterSessions::class)->report($session);

    expect($r['tips'])->toBe(500)
        ->and($r['discounts'])->toBe(200)
        ->and($r['payments_by_method']['cash'])->toBe(6000)
        ->and($r['payments_by_method']['card'])->toBe(4000)
        ->and($r['refunds_by_method']['card'])->toBe(1000)
        ->and($r['sales_by_type']['pickup'])->toBe(10300)
        ->and($r['cash_sales'])->toBe(6000);
});

it('closes the drawer by a denomination tally and stores it', function (): void {
    [$session, $owner] = zSession();

    // 1×$100 + 3×$20 = $160.00 counted, whatever is typed in the total box.
    $closed = app(RegisterSessions::class)->close($session, 0, $owner, null, [10000 => 1, 2000 => 3]);

    expect($closed->counted_cash_minor)->toBe(16000)
        ->and($closed->denominations)->toBe([10000 => 1, 2000 => 3]);
});
