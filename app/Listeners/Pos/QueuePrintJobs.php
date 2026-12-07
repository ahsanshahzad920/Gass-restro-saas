<?php

declare(strict_types=1);

namespace App\Listeners\Pos;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\Orders\OrderPlaced;
use App\Events\Orders\PaymentCaptured;
use App\Models\Order;
use App\Support\Modules\ModuleListener;
use App\Support\Printing\Printing;

/** New orders go to the kitchen printers; fully paid orders get a receipt. */
final class QueuePrintJobs extends ModuleListener
{
    public function module(): string
    {
        return 'pos';
    }

    protected function react(object $event): void
    {
        if ($event instanceof OrderPlaced) {
            $order = Order::query()->findOrFail($event->order->id);
            // Online orders still waiting for the card / PayPal payment go to the kitchen once paid.
            if ($order->status !== OrderStatus::AwaitingPayment) {
                app(Printing::class)->kitchen($order);
            }
        }

        if ($event instanceof PaymentCaptured) {
            $order = Order::query()->findOrFail($event->order->id);
            if ($order->payment_status === PaymentStatus::Paid) {
                app(Printing::class)->receipt($order);
            }
        }
    }
}
