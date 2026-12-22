<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use Database\Seeders\Demo\HrDemo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seed the HR demo for a restaurant. HrDemo is guarded (it skips a section that already has data);
 * --fresh wipes this tenant's HR rows first so the staff-login links and realistic names re-seed.
 */
class HrDemoSeed extends Command
{
    protected $signature = 'hr:demo-seed {--restaurant=baobab-table : Restaurant slug} {--fresh : Wipe this tenant\'s HR data and reseed}';

    protected $description = 'Seed (or, with --fresh, reset and reseed) the HR demo for a restaurant.';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Does not run in production.');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->where('slug', (string) $this->option('restaurant'))->first();
        if ($tenant === null) {
            $this->error('Restaurant not found: '.$this->option('restaurant'));

            return self::FAILURE;
        }

        $fresh = (bool) $this->option('fresh');

        $tenant->run(function () use ($tenant, $fresh): void {
            if ($fresh) {
                $this->wipe((int) $tenant->getTenantKey());
                $this->info('Wiped existing HR data.');
            }
            HrDemo::run();
        });

        $this->info($fresh ? 'HR demo reseeded.' : 'HR demo seeded (existing sections kept).');

        return self::SUCCESS;
    }

    /** Delete every hr_* row for one tenant, FK checks off so order does not matter. */
    private function wipe(int $tenantId): void
    {
        $tables = collect(Schema::getTableListing())->filter(fn (string $t): bool => str_contains($t, 'hr_'))->values();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($tables as $table) {
            if (Schema::hasColumn($table, 'tenant_id')) {
                DB::table($table)->where('tenant_id', $tenantId)->delete();
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }
}
