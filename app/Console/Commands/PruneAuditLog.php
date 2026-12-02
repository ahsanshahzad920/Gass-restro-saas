<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Activity;
use App\Support\Settings\PlatformSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Deletes platform audit entries older than security.audit_retention_days (default 365). Restaurant logs are not touched. */
#[Signature('audit:prune')]
#[Description('Delete platform audit log entries older than the retention setting')]
final class PruneAuditLog extends Command
{
    public function handle(PlatformSettings $settings): int
    {
        $days = max(30, (int) $settings->get('security.audit_retention_days', '365'));
        $n = Activity::query()->whereIn('log_name', ['platform', 'billing', 'impersonation'])->where('created_at', '<', now()->subDays($days))->delete();
        $this->components->info("Deleted {$n} audit entries older than {$days} days.");

        return self::SUCCESS;
    }
}
