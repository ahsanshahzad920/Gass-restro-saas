<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Orders\ChangeOrderStatus;
use App\Actions\Orders\PlaceOrder;
use App\Actions\Orders\TakePayment;
use App\Enums\MembershipStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\TenantRole;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Database\Seeders\DemoSeeder;

/**
 * Trading history for the website-theme demo restaurants (Saffron House, Sweet Swirl, Stack'd Burgers), so their
 * back-office dashboards show the full design: ~60 days of orders through the real actions, card / cash / online
 * payments, a manager and a cashier, and today's trading so far (two orders still in the kitchen).
 * Demo restaurants only (tenants.is_demo); runs inside the tenant and does nothing if it already has orders.
 */
final class ThemeHistoryDemo
{
    public static function run(string $slug, int $days = 60): void
    {
        if (Order::query()->count() > 20) {
            return;
        }

        mt_srand(crc32($slug));
        self::staff($slug);
        $items = MenuItem::query()->with('addonGroups.addons')->where('is_active', true)->get();
        $branch = Branch::query()->first();
        if ($items->isEmpty() || $branch === null) {
            return;
        }
        $customers = Customer::query()->pluck('id')->all();
        $staff = Membership::query()->where('status', MembershipStatus::Active)->pluck('user_id')->all();
        $place = app(PlaceOrder::class);
        $status = app(ChangeOrderStatus::class);
        $pay = app(TakePayment::class);
        $tz = (string) (tenant()?->getAttribute('timezone') ?: config('app.timezone'));

        for ($day = $days; $day >= 0; $day--) {
            $date = now($tz)->subDays($day);
            $weekend = in_array($date->isoWeekday(), [5, 6, 7], true);
            $count = $day === 0 ? 6 : 6 + mt_rand(0, 4) + ($weekend ? 4 : 0);

            for ($n = 0; $n < $count; $n++) {
                $hour = mt_rand(11, 21);
                if ($day === 0 && $hour >= (int) now($tz)->format('G')) {
                    $hour = max(9, (int) now($tz)->format('G') - 1);
                }
                $lines = [];
                foreach ($items->random(min($items->count(), mt_rand(1, 3))) as $item) {
                    $addons = [];
                    foreach ($item->addonGroups as $group) {
                        if ($group->min_select > 0 && $group->addons->isNotEmpty()) {
                            $addons[$group->addons->random()->id] = 1;
                        }
                    }
                    $lines[] = ['menu_item_id' => $item->id, 'quantity' => mt_rand(1, 2), 'addons' => $addons];
                }

                $type = [OrderType::DineIn, OrderType::DineIn, OrderType::Pickup, OrderType::Delivery][mt_rand(0, 3)];
                $channel = match (true) {
                    $type === OrderType::Delivery => OrderChannel::Website,
                    $type === OrderType::DineIn && mt_rand(0, 3) === 0 => OrderChannel::TableQr,
                    default => OrderChannel::Pos,
                };
                $order = $place->handle($branch, $type, $channel, $lines, [
                    'customer_id' => mt_rand(0, 2) === 0 && $customers !== [] ? $customers[array_rand($customers)] : null,
                    'created_by_id' => $channel === OrderChannel::Pos && $staff !== [] ? $staff[array_rand($staff)] : null,
                    'customer_name' => 'Guest',
                ]);

                // Today: the last two orders are still being prepared.
                $inKitchen = $day === 0 && $n >= $count - 2;
                $steps = $inKitchen ? [OrderStatus::Accepted, OrderStatus::Preparing]
                    : [OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Ready, ...($type === OrderType::Delivery ? [OrderStatus::OutForDelivery] : []), OrderStatus::Completed];
                foreach ($steps as $next) {
                    $status->handle($order, $next);
                }
                $method = $channel === OrderChannel::Website ? 'online' : (mt_rand(0, 9) < 3 ? 'cash' : 'card');
                $pay->pay($order, $method, $order->fresh()->total_minor);

                $at = $date->copy()->setTime($hour, mt_rand(0, 59))->utc();
                $order->forceFill(['placed_at' => $at, 'accepted_at' => $at, 'completed_at' => $inKitchen ? null : $at->copy()->addMinutes(35), 'business_date' => $date->toDateString()])->save();
                OrderPayment::query()->where('order_id', $order->id)->update(['paid_at' => $at->copy()->addMinutes(40)]);
                OrderStatusHistory::query()->where('order_id', $order->id)->update(['created_at' => $at]);
            }
        }
    }

    /** A manager and a cashier besides the owner. */
    private static function staff(string $slug): void
    {
        foreach ([['manager', 'Priya Shah', TenantRole::Manager], ['cashier', 'Leo Martins', TenantRole::Cashier]] as [$key, $name, $role]) {
            $email = $slug.'-'.$key.'@example.com';
            $user = User::query()->where('email', $email)->first()
                ?? User::factory()->create(['email' => $email, 'name' => $name, 'password' => DemoSeeder::PASSWORD, 'email_verified_at' => now()]);
            if (! Membership::query()->where('user_id', $user->id)->exists()) {
                (new Membership)->forceFill(['user_id' => $user->id, 'status' => MembershipStatus::Active])->save();
            }
            $user->unsetRelation('roles')->syncRoles([$role->value]);
        }
    }
}
