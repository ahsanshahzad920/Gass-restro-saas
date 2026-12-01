<?php

declare(strict_types=1);

namespace App\Support\Delivery;

use App\Actions\Orders\PlaceOrder;
use App\Enums\OrderChannel;
use App\Enums\OrderType;
use App\Models\Branch;
use App\Models\Integration;
use App\Models\MenuItem;
use App\Models\Order;
use Illuminate\Validation\ValidationException;

/** Chooses the driver for an integration and turns incoming delivery orders into our orders. */
final class Aggregators
{
    /** @return array<string, string> provider => label */
    public static function providers(): array
    {
        return ['uber_eats' => 'Uber Eats'];
    }

    public function driver(Integration $integration): AggregatorDriver
    {
        return match ([$integration->provider, $integration->driver]) {
            ['uber_eats', 'live'] => app(UberEatsDriver::class),
            default => app(FakeUberEatsDriver::class),
        };
    }

    /**
     * Idempotent: the same delivery order sent twice creates one order.
     *
     * @param  array<string, mixed>  $payload
     */
    public function receive(Integration $integration, array $payload): Order
    {
        $parsed = $this->driver($integration)->parseOrder($payload);
        $items = MenuItem::query()->whereIn('ulid', array_column($parsed['items'], 'menu_item_ulid'))->pluck('id', 'ulid');

        $lines = array_map(function (array $line) use ($items): array {
            $id = $items[$line['menu_item_ulid']] ?? throw ValidationException::withMessages(['items' => 'Unknown item '.$line['menu_item_ulid']]);

            return ['menu_item_id' => $id, 'quantity' => $line['quantity'], 'notes' => $line['notes']];
        }, $parsed['items']);

        return app(PlaceOrder::class)->handle(Branch::query()->findOrFail($integration->branch_id), OrderType::Delivery, OrderChannel::Api, $lines, [
            'customer_name' => $parsed['customer_name'], 'notes' => $parsed['notes'],
            'external_source' => $integration->provider, 'external_id' => $parsed['external_id'],
            'idempotency_key' => $integration->provider.':'.$parsed['external_id'],
        ]);
    }
}
