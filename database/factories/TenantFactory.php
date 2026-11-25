<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TenantStatus;
use App\Models\Currency;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => $name = fake()->unique()->company().' Kitchen',
            'slug' => Str::limit(Str::slug($name), 50, '').'-'.Str::lower(Str::random(6)),
            'owner_id' => User::factory(),
            'status' => TenantStatus::Active,
            'currency_code' => Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'decimals' => 2])->code,
            'approved_at' => now(),
        ];
    }
}
