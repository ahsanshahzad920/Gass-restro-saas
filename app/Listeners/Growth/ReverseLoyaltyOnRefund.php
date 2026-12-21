<?php

declare(strict_types=1);

namespace App\Listeners\Growth;

use App\Events\Orders\OrderRefunded;
use App\Models\Order;
use App\Support\Growth\Loyalty;
use App\Support\Modules\ModuleListener;

/** A refund takes back the loyalty points earned on the refunded portion of the order. */
final class ReverseLoyaltyOnRefund extends ModuleListener
{
    public function module(): string
    {
        return 'growth';
    }

    protected function react(object $event): void
    {
        if (! $event instanceof OrderRefunded) {
            return;
        }

        $order = Order::query()->find($event->order->id);
        if ($order === null || $order->is_test) {
            return;
        }

        app(Loyalty::class)->syncRefund($order);
    }
}
