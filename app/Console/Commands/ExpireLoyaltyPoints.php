<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\Growth\Loyalty;
use App\Support\Modules\TenantModules;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('loyalty:expire')]
#[Description('Expire loyalty points and gifts past their date and update tiers, in every restaurant with Customers & Growth on')]
final class ExpireLoyaltyPoints extends Command
{
    public function handle(TenantModules $modules): int
    {
        Tenant::query()->each(function (Tenant $tenant) use ($modules): void {
            if ($modules->enabled($tenant, 'growth')) {
                [$points, $gifts] = $tenant->run(fn () => [app(Loyalty::class)->expire(), app(Loyalty::class)->upkeep()]);
                $this->line("{$tenant->slug}: {$points} points and {$gifts} gifts expired, tiers updated");
            }
        });

        return self::SUCCESS;
    }
}
