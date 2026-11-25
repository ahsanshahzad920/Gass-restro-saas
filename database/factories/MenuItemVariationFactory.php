<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MenuItem;
use App\Models\MenuItemVariation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MenuItemVariation>
 */
class MenuItemVariationFactory extends Factory
{
    protected $model = MenuItemVariation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'menu_item_id' => MenuItem::factory(),
            'name' => ['en' => fake()->randomElement(['Small', 'Medium', 'Large'])],
            'price_minor' => fake()->numberBetween(400, 3500),
        ];
    }
}
