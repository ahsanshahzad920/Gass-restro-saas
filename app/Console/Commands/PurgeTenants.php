<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Tenants\PurgeTenant;
use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * tenants:purge --test        hard-deletes every restaurant flagged is_test (automated checks)
 * tenants:purge --test SLUG   marks SLUG as a test restaurant first, then deletes it (used by tools/*.mjs)
 * tenants:purge --deleted     hard-deletes restaurants soft-deleted more than 30 days ago (scheduled daily)
 */
#[Signature('tenants:purge {slugs?*} {--test} {--deleted}')]
#[Description('Permanently delete test restaurants or restaurants deleted more than 30 days ago')]
final class PurgeTenants extends Command
{
    public function handle(PurgeTenant $purge): int
    {
        if ($this->option('test') && $this->argument('slugs') !== []) {
            Tenant::query()->whereIn('slug', (array) $this->argument('slugs'))->update(['is_test' => true]);
        }

        $query = Tenant::withTrashed();
        if ($this->option('deleted')) {
            $query->onlyTrashed()->where('deleted_at', '<', now()->subDays(30));
        } elseif ($this->option('test')) {
            $query->where('is_test', true);
        } else {
            $this->components->error('Pass --test or --deleted.');

            return self::FAILURE;
        }

        $n = 0;
        foreach ($query->get() as $tenant) {
            if ($tenant instanceof Tenant) {
                $purge->handle($tenant);
                $this->line('Deleted '.$tenant->slug);
                $n++;
            }
        }
        $this->components->info("Restaurants permanently deleted: {$n}");

        return self::SUCCESS;
    }
}
