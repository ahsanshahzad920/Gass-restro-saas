<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    protected $model = OrderItem::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'name' => Str::title(fake()->words(3, true)),
            'quantity' => 1,
            'unit_price_minor' => $price = fake()->numberBetween(400, 3500),
            'total_minor' => $price,
        ];
    }
}
