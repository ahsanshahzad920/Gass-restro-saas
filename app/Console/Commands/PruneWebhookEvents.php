<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\WebhookEvent;
use App\Support\Settings\PlatformSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Deletes processed and ignored billing webhooks older than the retention setting (default 90 days). Failed ones stay. */
#[Signature('webhooks:prune')]
#[Description('Delete old processed billing webhook events')]
final class PruneWebhookEvents extends Command
{
    public function handle(PlatformSettings $settings): int
    {
        $days = max(7, (int) $settings->get('billing.webhook_retention_days', '90'));
        $n = WebhookEvent::query()->whereIn('status', ['processed', 'ignored'])->where('created_at', '<', now()->subDays($days))->delete();
        $this->components->info("Deleted {$n} webhook events older than {$days} days.");

        return self::SUCCESS;
    }
}
