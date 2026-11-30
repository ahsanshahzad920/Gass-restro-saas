<?php

declare(strict_types=1);

use App\Actions\Orders\PlaceOrder;
use App\Actions\Orders\TakePayment;
use App\Enums\OrderChannel;
use App\Enums\OrderType;
use App\Enums\ReasonType;
use App\Filament\Restaurant\Resources\OrderResource\ManageOrders;
use App\Filament\Restaurant\Resources\PaymentResource\ManagePayments;
use App\Filament\Restaurant\Resources\ReasonResource\ManageReasons;
use App\Models\Branch;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Reason;

it('Orders: owner opens every screen, other restaurants stay hidden', function (): void {
    $other = withAllModules(restaurant('second-place'));
    $foreign = $other->run(function (): array {
        $category = MenuCategory::query()->create(['name' => ['en' => 'Theirs']]);
        $item = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Their dish'], 'price_minor' => 1500, 'is_active' => true]);
        $order = app(PlaceOrder::class)->handle(Branch::query()->firstOrFail(), OrderType::Pickup, OrderChannel::Pos, [['menu_item_id' => $item->id, 'quantity' => 2]]);
        $payment = app(TakePayment::class)->pay($order, 'card', 3000);

        return [
            ManageOrders::class => [$order], ManagePayments::class => [$payment],
            ManageReasons::class => [Reason::query()->create(['type' => ReasonType::Cancel, 'label' => ['en' => 'Theirs']])],
        ];
    });

    moduleSmoke(withAllModules(restaurant()), $other, ['orders', 'payments', 'reasons', 'daily-finances'], $foreign);
});
