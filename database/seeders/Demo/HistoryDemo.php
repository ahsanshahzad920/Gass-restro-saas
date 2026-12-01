<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Orders\ChangeOrderStatus;
use App\Actions\Orders\PlaceOrder;
use App\Actions\Orders\TakePayment;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderStatusHistory;
use App\Models\User;

/**
 * Thirty days of trading at both branches, so dashboards and reports have something to show.
 * Orders go through the real actions (stock, loyalty and gift cards react), then their dates are moved back.
 */
final class HistoryDemo
{
    public static function run(): void
    {
        if (Order::query()->count() > 20) {
            return;
        }

        mt_srand(42);
        $items = MenuItem::query()->with('addonGroups.addons')->where('is_active', true)->get();
        $customers = Customer::query()->pluck('id')->all();
        $staff = User::query()->whereIn('email', ['owner@example.com', 'manager@example.com', 'cashier@example.com'])->pluck('id')->all();
        $place = app(PlaceOrder::class);
        $status = app(ChangeOrderStatus::class);
        $pay = app(TakePayment::class);

        foreach (Branch::query()->get() as $b => $branch) {
            for ($day = 30; $day >= 1; $day--) {
                $count = ($b === 0 ? 6 : 3) + mt_rand(0, 3) + (in_array(now()->subDays($day)->isoWeekday(), [5, 6], true) ? 3 : 0);

                for ($n = 0; $n < $count; $n++) {
                    $lines = [];
                    foreach ($items->random(mt_rand(1, 3)) as $item) {
                        $addons = [];
                        foreach ($item->addonGroups as $group) {
                            if ($group->min_select > 0) {
                                $addons[$group->addons->random()->id] = 1;
                            }
                        }
                        $lines[] = ['menu_item_id' => $item->id, 'quantity' => mt_rand(1, 2), 'addons' => $addons];
                    }

                    $type = [OrderType::DineIn, OrderType::DineIn, OrderType::Pickup, OrderType::Delivery][mt_rand(0, 3)];
                    $order = $place->handle($branch, $type, $type === OrderType::Delivery ? OrderChannel::Api : OrderChannel::Pos, $lines, [
                        'customer_id' => mt_rand(0, 2) === 0 && $customers !== [] ? $customers[array_rand($customers)] : null,
                        'created_by_id' => $type === OrderType::Delivery ? null : $staff[array_rand($staff)],
                        'customer_name' => 'Guest',
                    ]);

                    foreach ([OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Ready, ...($type === OrderType::Delivery ? [OrderStatus::OutForDelivery] : []), OrderStatus::Completed] as $next) {
                        $status->handle($order, $next);
                    }
                    $pay->pay($order, mt_rand(0, 2) === 0 ? 'cash' : 'card', $order->fresh()->total_minor);

                    $at = now()->subDays($day)->setTime(mt_rand(11, 21), mt_rand(0, 59));
                    $order->forceFill(['placed_at' => $at, 'accepted_at' => $at, 'completed_at' => $at->copy()->addMinutes(40), 'business_date' => $at->toDateString()])->save();
                    OrderPayment::query()->where('order_id', $order->id)->update(['paid_at' => $at->copy()->addMinutes(45)]);
                    OrderStatusHistory::query()->where('order_id', $order->id)->update(['created_at' => $at]);
                }
            }
        }
    }
}
