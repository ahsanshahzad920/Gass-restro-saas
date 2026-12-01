<?php

declare(strict_types=1);

use App\Actions\Orders\ChangeOrderStatus;
use App\Actions\Orders\PlaceOrder;
use App\Actions\Orders\TakePayment;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Support\Reports\ReportFilters;
use App\Support\Reports\SalesReports;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** @return array{0: Order, 1: MenuItem} */
function splitOrder(): array
{
    $category = MenuCategory::query()->create(['name' => ['en' => 'Mains']]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Curry'], 'price_minor' => 1000, 'is_active' => true]);
    $side = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Naan'], 'price_minor' => 300, 'is_active' => true]);
    $order = app(PlaceOrder::class)->handle(Branch::query()->firstOrFail(), OrderType::Pickup, OrderChannel::Pos, [
        ['menu_item_id' => $dish->id, 'quantity' => 2], ['menu_item_id' => $side->id, 'quantity' => 1],
    ]);

    return [$order, $dish];
}

it('split by item: a paid line cannot be paid again', function (): void {
    restaurant()->run(function (): void {
        [$order] = splitOrder();
        $pay = app(TakePayment::class);
        $curry = $order->items()->orderBy('id')->firstOrFail();

        $pay->pay($order, 'card', $curry->total_minor, items: [$curry->id => 2]);

        expect($pay->paidItems($order))->toBe([$curry->id => 2])
            ->and($order->total_minor - $pay->paid($order))->toBe((int) $order->items()->whereKeyNot($curry->id)->sum('total_minor'));
        expect(fn () => $pay->pay($order, 'card', $curry->total_minor, items: [$curry->id => 1]))->toThrow(ValidationException::class);
    });
});

it('a round added after payment leaves a balance due that blocks closing and shows in the payments report', function (): void {
    restaurant()->run(function (): void {
        [$order, $dish] = splitOrder();
        $pay = app(TakePayment::class);
        $pay->pay($order, 'cash', $order->total_minor);

        $order = app(PlaceOrder::class)->addItems($order->refresh(), [['menu_item_id' => $dish->id, 'quantity' => 1]]);
        $due = $order->total_minor - $pay->paid($order);
        expect($due)->toBe(1000);

        expect(fn () => app(ChangeOrderStatus::class)->handle($order, OrderStatus::Completed))->toThrow(ValidationException::class, 'balance due');

        $pay->pay($order, 'card', $due);
        $report = collect(SalesReports::all())->firstWhere('key', 'payments');
        $rows = ($report->rows)(new ReportFilters(CarbonImmutable::now()->subDays(2), CarbonImmutable::now()->addDays(2), null));
        expect(array_sum(array_column($rows, 'count')))->toBe(2)
            ->and(array_sum(array_column($rows, 'amount')))->toBe($order->refresh()->total_minor);
    });
});

it('a partial refund returns money but keeps the lines paid and the amount due unchanged', function (): void {
    restaurant()->run(function (): void {
        [$order] = splitOrder();
        $pay = app(TakePayment::class);
        $curry = $order->items()->orderBy('id')->firstOrFail();
        $payment = $pay->pay($order, 'card', $curry->total_minor, items: [$curry->id => 2]);
        $dueBefore = $order->total_minor - $pay->paid($order);

        $pay->refund($payment, 500, 'Cold');
        $order->refresh();

        expect($order->total_minor - $pay->paid($order))->toBe($dueBefore)
            ->and($pay->paidItems($order))->toBe([$curry->id => 2])
            ->and($order->refunded_minor)->toBe(500)
            ->and($order->payment_status)->toBe(PaymentStatus::PartiallyRefunded);
        expect(fn () => $pay->pay($order, 'card', 1000, items: [$curry->id => 1]))->toThrow(ValidationException::class);
    });
});
