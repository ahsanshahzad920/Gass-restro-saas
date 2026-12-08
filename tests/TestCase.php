<?php

declare(strict_types=1);

namespace Tests;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /**
     * Reference data, roles, plans and landing content are seeded once, right after the schema is
     * loaded; every test then runs in a transaction on top (RefreshDatabase), so nothing is re-seeded per test.
     */
    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        // Any external call a test did not fake (Stripe, PayPal, Uber, Google, Anthropic…) fails at once instead of waiting on the network.
        Http::preventStrayRequests();
    }
}
