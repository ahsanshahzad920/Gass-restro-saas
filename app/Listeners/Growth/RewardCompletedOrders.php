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

        // QA test orders never earn loyalty points or move customer totals.
        if ($order->is_test) {
            return;
        }

        if ($order->customer_id !== null) {
            $customer = Customer::query()->find($order->customer_id);
            $customer?->forceFill([
                'orders_count' => Order::query()->where('customer_id', $customer->id)->where('status', 'completed')->where('is_test', false)->count(),
                'total_spent_minor' => (int) Order::query()->where('customer_id', $customer->id)->where('status', 'completed')->where('is_test', false)->sum(\Illuminate\Support\Facades\DB::raw('total_minor - refunded_minor')),
                'last_order_at' => $order->completed_at,
            ])->save();
        }

        app(Loyalty::class)->earn($order);
    }
}
