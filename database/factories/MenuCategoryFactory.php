<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MenuCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MenuCategory>
 */
class MenuCategoryFactory extends Factory
{
    protected $model = MenuCategory::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => ['en' => $name = Str::title(fake()->unique()->words(2, true))],
            'slug' => Str::slug($name),
        ];
    }
}
