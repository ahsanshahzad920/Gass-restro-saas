<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Addon;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Domain;
use App\Models\MenuItem;
use App\Models\MenuItemVariation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantGateway;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    tenancy()->initialize($this->tenant);
});

it('creates every factory model', function (string $model): void {
    expect($model::factory()->create()->exists)->toBeTrue();
})->with([
    Addon::class, Branch::class, Customer::class, DiningTable::class, MenuItem::class, MenuItemVariation::class,
    Order::class, OrderItem::class, Plan::class, Subscription::class, User::class,
]);

it('allows one primary domain per tenant', function (): void {
    Domain::factory()->for($this->tenant)->create(['is_primary' => true]);
    Domain::factory()->for($this->tenant)->count(2)->create(['is_primary' => false]);

    expect(fn () => Domain::factory()->for($this->tenant)->create(['is_primary' => true]))->toThrow(QueryException::class);
});

it('allows one default branch per tenant', function (): void {
    Branch::factory()->create(['is_default' => true]);
    Branch::factory()->count(2)->create();

    expect(fn () => Branch::factory()->create(['is_default' => true]))->toThrow(QueryException::class);
});

it('allows one live subscription per tenant while keeping history', function (): void {
    Subscription::factory()->count(2)->create(['status' => SubscriptionStatus::Expired]);
    Subscription::factory()->create(['status' => SubscriptionStatus::Active]);

    expect(fn () => Subscription::factory()->create(['status' => SubscriptionStatus::Trialing]))->toThrow(QueryException::class);
});

it('lets guests repeat an email but keeps registered accounts unique', function (): void {
    Customer::factory()->count(2)->create(['email' => 'sam@example.com']);
    Customer::factory()->create(['email' => 'sam@example.com', 'password' => 'secret-password']);

    expect(fn () => Customer::factory()->create(['email' => 'sam@example.com', 'password' => 'another']))
        ->toThrow(QueryException::class);

    $other = Tenant::factory()->create();

    expect($other->run(fn () => Customer::factory()->create(['email' => 'sam@example.com', 'password' => 'x']))->exists)->toBeTrue();
});

it('rejects an order whose total does not add up', function (): void {
    expect(fn () => Order::factory()->create(['subtotal_minor' => 1000, 'tip_minor' => 200, 'total_minor' => 1000]))
        ->toThrow(QueryException::class, 'orders_total');
});

it('rejects refunding more than the order total', function (): void {
    $order = Order::factory()->create(['subtotal_minor' => 1000, 'total_minor' => 1000]);

    expect(fn () => $order->forceFill(['refunded_minor' => 1001])->save())->toThrow(QueryException::class, 'orders_refund_limit');
});

it('rejects a replayed checkout', function (): void {
    Order::factory()->create(['idempotency_key' => 'cart-1']);

    expect(fn () => Order::factory()->create(['idempotency_key' => 'cart-1']))->toThrow(QueryException::class);
});

it('keeps order lines readable after the menu item is removed', function (): void {
    $item = MenuItem::factory()->create();
    $line = OrderItem::factory()->create(['menu_item_id' => $item->id, 'name' => 'Smoked Brisket Roll']);

    $item->delete();

    expect($line->fresh()->name)->toBe('Smoked Brisket Roll')
        ->and(fn () => $item->forceDelete())->toThrow(QueryException::class);
});

it('rejects impossible ratings, coupons, reservations and schedules', function (string $table, array $row): void {
    $branch = Branch::factory()->create();
    $row = array_map(fn ($v) => $v === ':branch' ? $branch->id : $v, $row);

    expect(fn () => DB::table($table)->insert($row + ['tenant_id' => $this->tenant->id]))
        ->toThrow(QueryException::class, 'Check constraint');
})->with([
    'rating' => ['reviews', ['author_name' => 'Sam', 'rating' => 6]],
    'percent without value' => ['coupons', ['code' => 'HALF', 'type' => 'percentage']],
    'percent over 100' => ['coupons', ['code' => 'HALF', 'type' => 'percentage', 'percent' => 150]],
    'reservation ends early' => ['reservations', ['ulid' => '01hzzzzzzzzzzzzzzzzzzzzzzz', 'branch_id' => ':branch', 'name' => 'Sam', 'phone' => '1', 'party_size' => 2, 'starts_at' => '2030-01-01 20:00', 'ends_at' => '2030-01-01 19:00']],
    'radius zone without radius' => ['delivery_zones', ['branch_id' => ':branch', 'name' => 'North', 'type' => 'radius']],
    'addon group range' => ['addon_groups', ['name' => '{"en":"Sauce"}', 'min_select' => 3, 'max_select' => 1]],
    'weekday' => ['opening_hours', ['branch_id' => ':branch', 'weekday' => 0, 'opens_at' => '09:00', 'closes_at' => '17:00']],
]);

it('encrypts gateway credentials at rest and hides them', function (): void {
    $gateway = TenantGateway::query()->create(['gateway' => 'stripe', 'credentials' => ['secret' => 'sk_test_123']]);

    expect(DB::table('tenant_gateways')->value('credentials'))->not->toContain('sk_test_123')
        ->and($gateway->fresh()->credentials)->toBe(['secret' => 'sk_test_123'])
        ->and($gateway->toArray())->not->toHaveKey('credentials');
});

it('does not allow order money or status to be mass assigned', function (): void {
    expect((new Order)->isFillable('total_minor'))->toBeFalse()
        ->and((new Order)->isFillable('status'))->toBeFalse()
        ->and((new Order)->isFillable('payment_status'))->toBeFalse();
});

it('keeps unpaid online orders off the live board', function (): void {
    Order::factory()->create(['status' => OrderStatus::AwaitingPayment]);
    Order::factory()->create(['status' => OrderStatus::Completed]);
    $new = Order::factory()->create(['status' => OrderStatus::New]);

    expect(Order::query()->onBoard()->pluck('id')->all())->toBe([$new->id]);
});

it('translates menu items and keeps a searchable name', function (): void {
    $item = MenuItem::factory()->create(['name' => ['en' => 'Charcoal Chicken', 'ur' => 'کوئلہ چکن']]);

    expect($item->search_name)->toBe('charcoal chicken');

    app()->setLocale('ur');

    expect($item->fresh()->name)->toBe('کوئلہ چکن');
});
