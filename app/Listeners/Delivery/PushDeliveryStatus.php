<?php

declare(strict_types=1);

namespace App\Listeners\Delivery;

use App\Events\Orders\OrderStatusChanged;
use App\Models\Integration;
use App\Models\Order;
use App\Support\Delivery\Aggregators;
use App\Support\Modules\ModuleListener;
use Throwable;

/** Tells the delivery app when we accept, cancel or finish its order. Failures are kept on the integration. */
final class PushDeliveryStatus extends ModuleListener
{
    public function module(): string
    {
        return 'delivery';
    }

    protected function react(object $event): void
    {
        if (! $event instanceof OrderStatusChanged || $event->order->external_source === null) {
            return;
        }

        $order = Order::query()->findOrFail($event->order->id);
        $integration = Integration::query()->where('provider', $order->external_source)->where('branch_id', $order->branch_id)->where('is_enabled', true)->first();

        if ($integration === null) {
            return;
        }

        try {
            app(Aggregators::class)->driver($integration)->pushStatus($integration, $order);
        } catch (Throwable $e) {
            $integration->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 255)])->save();
        }
    }
}
