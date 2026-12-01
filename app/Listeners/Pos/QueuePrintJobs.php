<?php

declare(strict_types=1);

namespace App\Listeners\Pos;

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
            app(Printing::class)->kitchen(Order::query()->findOrFail($event->order->id));
        }

        if ($event instanceof PaymentCaptured) {
            $order = Order::query()->findOrFail($event->order->id);
            if ($order->payment_status === PaymentStatus::Paid) {
                app(Printing::class)->receipt($order);
            }
        }
    }
}
