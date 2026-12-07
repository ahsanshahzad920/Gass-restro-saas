<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\OrderType;
use App\Events\Orders\OrderStatusChanged;
use App\Models\Order;
use App\Support\Delivery\UberDirect;

/** Kitchen marks a website delivery order Ready → book the Uber Direct courier (when the owner chose that). */
final class DispatchUberDirect
{
    public function handle(OrderStatusChanged $event): void
    {
        $order = Order::query()->find($event->order->id);
        if ($order !== null && $order->type === OrderType::Delivery && $order->delivery_provider_id === null) {
            app(UberDirect::class)->dispatchWhenReady($order);
        }
    }
}
