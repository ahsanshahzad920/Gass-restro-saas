<?php

declare(strict_types=1);

namespace App\Support\Delivery;

use App\Models\Integration;
use App\Models\MenuItem;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * A delivery app (Uber Eats now; DoorDash or Menulog later). Orders arrive by webhook and become
 * ordinary orders through PlaceOrder, so they reach the KDS like any other.
 */
interface AggregatorDriver
{
    public function verify(Request $request, Integration $integration): bool;

    /**
     * @param  array<string, mixed>  $payload
     * @return array{external_id: string, customer_name: string, notes: ?string, items: list<array{menu_item_ulid: string, quantity: int, notes: ?string}>}
     */
    public function parseOrder(array $payload): array;

    /** @param Collection<int, MenuItem> $items */
    public function syncMenu(Integration $integration, Collection $items): void;

    public function pushStatus(Integration $integration, Order $order): void;
}
