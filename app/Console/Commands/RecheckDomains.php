<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\DomainDnsStatus;
use App\Jobs\CheckCustomDomain;
use App\Models\Domain;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('domains:recheck')]
#[Description('Queue DNS checks for custom domains that are due one')]
class RecheckDomains extends Command
{
    public function handle(): int
    {
        $queued = 0;

        Domain::withoutTenancy()
            ->where(fn (Builder $due) => $due
                // New domains: often on the first day, then hourly until they expire.
                ->where(fn (Builder $new) => $new
                    ->where('dns_status', DomainDnsStatus::Pending)
                    ->where('created_at', '>', now()->subDays((int) config('dinein.dns.pending_days')))
                    ->where(fn (Builder $at) => $at
                        ->whereNull('last_checked_at')
                        ->orWhere('last_checked_at', '<', now()->subHour())
                        ->orWhere(fn (Builder $fresh) => $fresh
                            ->where('created_at', '>', now()->subDay())
                            ->where('last_checked_at', '<', now()->subMinutes(10)))))
                ->orWhere(fn (Builder $live) => $live
                    ->where('dns_status', DomainDnsStatus::Verified)
                    ->where('last_checked_at', '<', now()->subDay())))
            ->select('id')
            ->lazyById()
            ->each(function (Domain $domain) use (&$queued): void {
                CheckCustomDomain::dispatch($domain->id);
                $queued++;
            });

        $this->components->info("{$queued} domain checks queued.");

        return self::SUCCESS;
    }
}
