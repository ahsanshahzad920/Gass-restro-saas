<?php

declare(strict_types=1);

use App\Actions\Orders\PlaceOrder;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Filament\Restaurant\Pages\Pos;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * An order must never exist with nothing on it. Two doors have to stay shut: creation with no
 * lines (PlaceOrder), and voiding the last live item on the POS (which left #77 a zombie —
 * totals of 0, no kitchen ticket, but still counted).
 */

it('refuses to create an order with no lines', function (): void {
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();

    expect(fn () => app(PlaceOrder::class)->handle($branch, OrderType::DineIn, OrderChannel::Pos, []))
        ->toThrow(ValidationException::class);
})->group('browser');

it('refuses to add an empty round to an open order', function (): void {
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    $order = Order::factory()->create(['branch_id' => $branch->id, 'status' => OrderStatus::Preparing]);

    expect(fn () => app(PlaceOrder::class)->addItems($order, []))
        ->toThrow(ValidationException::class);
})->group('browser');

it('will not void the only live item left, pointing to cancel the order instead', function (): void {
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    $order = Order::factory()->create(['branch_id' => $branch->id, 'status' => OrderStatus::Preparing]);
    $a = OrderItem::factory()->create(['order_id' => $order->id, 'kitchen_status' => 'new', 'total_minor' => 1000, 'tax_minor' => 0]);
    $b = OrderItem::factory()->create(['order_id' => $order->id, 'kitchen_status' => 'new', 'total_minor' => 1000, 'tax_minor' => 0]);

    $live = Livewire::test(Pos::class)->set('orderId', $order->id);

    // First void is fine: one live item remains.
    $live->call('voidItem', $a->id, 'wrong order')->assertHasNoErrors();
    expect($a->fresh()->kitchen_status)->toBe('void');

    // Voiding the last one is blocked (a danger notification), and the item stays live.
    $live->call('voidItem', $b->id, 'changed mind')->assertNotified();
    expect($b->fresh()->kitchen_status)->toBe('new');
})->group('browser');
