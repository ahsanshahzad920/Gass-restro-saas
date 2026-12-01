<?php

declare(strict_types=1);

namespace App\Listeners\Growth;

use App\Events\Orders\OrderCompleted;
use App\Models\Customer;
use App\Models\Order;
use App\Support\Growth\Loyalty;
use App\Support\Modules\ModuleListener;

/** A completed order updates the customer's history and earns loyalty points. */
final class RewardCompletedOrders extends ModuleListener
{
    public function module(): string
    {
        return 'growth';
    }

    protected function react(object $event): void
    {
        if (! $event instanceof OrderCompleted) {
            return;
        }

        $order = Order::query()->findOrFail($event->order->id);

        if ($order->customer_id !== null) {
            $customer = Customer::query()->find($order->customer_id);
            $customer?->forceFill([
                'orders_count' => Order::query()->where('customer_id', $customer->id)->where('status', 'completed')->count(),
                'total_spent_minor' => (int) Order::query()->where('customer_id', $customer->id)->where('status', 'completed')->sum('total_minor'),
                'last_order_at' => $order->completed_at,
            ])->save();
        }

        app(Loyalty::class)->earn($order);
    }
}
