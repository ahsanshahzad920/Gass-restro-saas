<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Branch;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'number' => fake()->unique()->numberBetween(1, 9_999_999),
            'type' => OrderType::Pickup,
            'channel' => OrderChannel::Website,
            'status' => OrderStatus::New,
            'customer_name' => fake()->name(),
            'currency_code' => 'USD',
            'subtotal_minor' => $subtotal = fake()->numberBetween(1000, 8000),
            'total_minor' => $subtotal,
            'placed_at' => now(),
        ];
    }
}
