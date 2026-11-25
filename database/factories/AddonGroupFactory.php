<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AddonGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AddonGroup>
 */
class AddonGroupFactory extends Factory
{
    protected $model = AddonGroup::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => ['en' => 'Choose a sauce'],
            'min_select' => 0,
            'max_select' => 2,
        ];
    }
}
