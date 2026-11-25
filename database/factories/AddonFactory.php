<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Addon;
use App\Models\AddonGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Addon>
 */
class AddonFactory extends Factory
{
    protected $model = Addon::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'addon_group_id' => AddonGroup::factory(),
            'name' => ['en' => fake()->randomElement(['Garlic mayo', 'Smoked chilli', 'Mint yoghurt'])],
            'price_minor' => 75,
        ];
    }
}
