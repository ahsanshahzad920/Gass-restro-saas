<?php

declare(strict_types=1);

namespace App\Listeners\Inventory;

use App\Events\Orders\OrderCompleted;
use App\Events\Orders\OrderRefunded;
use App\Models\Order;
use App\Support\Inventory\Stock;
use App\Support\Modules\ModuleListener;
use App\Support\Settings\TenantSettings;

/** Stock follows orders: deducted when an order completes, put back after a full refund if the setting says so. */
final class DeductStockOnCompletion extends ModuleListener
{
    public function module(): string
    {
        return 'inventory';
    }

    protected function react(object $event): void
    {
        if ($event instanceof OrderCompleted) {
            app(Stock::class)->deductOrder(Order::query()->findOrFail($event->order->id));
        }

        if ($event instanceof OrderRefunded) {
            $order = Order::query()->findOrFail($event->order->id);
            if ($order->refunded_minor >= $order->total_minor && (bool) app(TenantSettings::class)->get('inventory.restock_on_refund')) {
                app(Stock::class)->reverseOrder($order);
            }
        }
    }
}
