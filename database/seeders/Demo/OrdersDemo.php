<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Orders\ChangeOrderStatus;
use App\Actions\Orders\PlaceOrder;
use App\Actions\Orders\TakePayment;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\ReasonType;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Reason;

/** Reason codes and a day of orders at Fitzroy: paid, in the kitchen, and one cancelled. */
final class OrdersDemo
{
    public static function reasons(): void
    {
        if (Reason::query()->exists()) {
            return;
        }

        foreach ([
            [ReasonType::Cancel, 'Guest left'], [ReasonType::Cancel, 'Entered by mistake'], [ReasonType::Refund, 'Food was cold'],
            [ReasonType::Refund, 'Wrong item'], [ReasonType::Void, 'Kitchen error'], [ReasonType::DiscountOverride, 'Regular guest'],
            [ReasonType::CashMovement, 'Change for the float'], [ReasonType::CashMovement, 'Supplier paid in cash'],
            [ReasonType::StockAdjustment, 'Spoiled'], [ReasonType::StockAdjustment, 'Stock count'],
        ] as $i => [$type, $label]) {
            Reason::query()->create(['type' => $type, 'label' => ['en' => $label], 'is_active' => true, 'sort' => $i]);
        }
    }

    public static function run(): void
    {
        self::reasons();

        if (Order::query()->exists()) {
            return;
        }

        $branch = Branch::query()->where('is_default', true)->firstOrFail();
        $items = MenuItem::query()->with('addonGroups.addons')->get()->keyBy(fn (MenuItem $i): string => (string) $i->getTranslation('name', 'en'));
        $line = function (string $name, int $qty = 1) use ($items): array {
            $item = $items[$name];
            $addons = [];
            foreach ($item->addonGroups as $group) {
                if ($group->min_select > 0) {
                    $addons[$group->addons->first()->id] = 1;
                }
            }

            return ['menu_item_id' => $item->id, 'quantity' => $qty, 'addons' => $addons];
        };

        $place = app(PlaceOrder::class);
        $status = app(ChangeOrderStatus::class);
        $pay = app(TakePayment::class);
        $table = DiningTable::query()->where('branch_id', $branch->id)->first();

        $paid = $place->handle($branch, OrderType::DineIn, OrderChannel::Pos, [$line('Jollof rice with chicken', 2), $line('Hibiscus cooler', 2)], ['table_id' => $table?->id]);
        foreach ([OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Completed] as $next) {
            $status->handle($paid, $next);
        }
        $pay->pay($paid, 'card', $paid->fresh()->total_minor);

        $takeaway = $place->handle($branch, OrderType::Pickup, OrderChannel::Pos, [$line('Suya beef skewers'), $line('Puff-puff')], ['customer_name' => 'Ade']);
        $status->handle($takeaway, OrderStatus::Accepted);
        $status->handle($takeaway, OrderStatus::Preparing);
        $pay->pay($takeaway, 'cash', 5000);

        $place->handle($branch, OrderType::DineIn, OrderChannel::TableQr, [$line('Doro wat'), $line('Ginger beer')], ['table_id' => $table?->id]);

        $cancelled = $place->handle($branch, OrderType::Pickup, OrderChannel::Pos, [$line('Malva pudding')]);
        $status->handle($cancelled, OrderStatus::Cancelled, null, 'Guest left');
    }
}
