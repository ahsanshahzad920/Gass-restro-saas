<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DomainType;
use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Domain>
 */
class DomainFactory extends Factory
{
    protected $model = Domain::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'domain' => fake()->unique()->domainWord().'-'.Str::lower(Str::random(6)).'.dinein.localhost',
            'type' => DomainType::Subdomain,
            'is_primary' => true,
        ];
    }
}
