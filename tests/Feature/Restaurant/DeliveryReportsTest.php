<?php

declare(strict_types=1);

use App\Actions\Orders\PlaceOrder;
use App\Actions\Orders\TakePayment;
use App\Enums\OrderChannel;
use App\Enums\OrderType;
use App\Models\Branch;
use App\Models\Integration;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Support\Delivery\FakeUberEatsDriver;

it('DeliveryReports: owner opens every screen, webhooks reach only their own restaurant', function (): void {
    $other = withAllModules(restaurant('second-place'));
    [$integration, $item] = $other->run(function (): array {
        $category = MenuCategory::query()->create(['name' => ['en' => 'Theirs']]);
        $item = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Their dish'], 'price_minor' => 1200, 'is_active' => true]);

        return [Integration::query()->create(['provider' => 'uber_eats', 'driver' => 'fake', 'is_enabled' => true, 'branch_id' => Branch::query()->value('id')]), $item];
    });
    $tenant = withAllModules(restaurant());
    $tenant->run(function (): void {
        $category = MenuCategory::query()->create(['name' => ['en' => 'Ours']]);
        $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Our dish'], 'price_minor' => 2500, 'is_active' => true]);
        $order = app(PlaceOrder::class)->handle(Branch::query()->firstOrFail(), OrderType::Pickup, OrderChannel::Pos, [['menu_item_id' => $dish->id, 'quantity' => 2]]);
        app(TakePayment::class)->pay($order, 'cash', 5000);
    });

    moduleSmoke($tenant, $other, ['hub', 'delivery-apps', 'reports/sales-report', 'reports/products-report', 'reports/categories-report', 'reports/payments-report', 'reports/tax-report', 'reports/staff-report', 'reports/inventory-report']);

    $payload = json_encode(FakeUberEatsDriver::sample([$item->ulid]));
    $post = fn (string $signature) => $this->call('POST', central('webhooks/delivery/'.$integration->ulid), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_UBER_SIGNATURE' => $signature], $payload);

    $post('wrong')->assertStatus(401);
    $post(hash_hmac('sha256', $payload, FakeUberEatsDriver::SECRET))->assertOk();
    $post(hash_hmac('sha256', $payload, FakeUberEatsDriver::SECRET))->assertOk();

    expect($other->run(fn () => Order::query()->where('external_source', 'uber_eats')->count()))->toBe(1)
        ->and($tenant->run(fn () => Order::query()->where('external_source', 'uber_eats')->count()))->toBe(0);
});
