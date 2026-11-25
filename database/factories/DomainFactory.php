<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DomainDnsStatus;
use App\Models\Domain;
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
        return ['domain' => 'menu-'.Str::lower(Str::random(8)).'.com'];
    }

    public function verified(): static
    {
        return $this->state(['dns_status' => DomainDnsStatus::Verified, 'verified_at' => now(), 'last_checked_at' => now()]);
    }
}
