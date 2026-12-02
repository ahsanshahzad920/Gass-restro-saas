<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Data every environment needs. Safe to run again. */
    public function run(): void
    {
        $this->call([ReferenceDataSeeder::class, RolesAndPermissionsSeeder::class, BillingSeeder::class, LandingSeeder::class, PlatformRolesSeeder::class]);
    }
}
