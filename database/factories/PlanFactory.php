<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'key' => 'plan-'.Str::lower(Str::random(8)),
            'name' => ['en' => 'Starter'],
            'limits' => ['menu_items' => 50, 'orders_per_month' => 200, 'staff_seats' => 2, 'branches' => 1],
            'features' => ['custom_domain' => false],
        ];
    }
}
