<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->streetName(),
            'slug' => 'branch-'.Str::lower(Str::random(8)),
            'city' => fake()->city(),
            'country_code' => 'US',
        ];
    }
}
