<?php

declare(strict_types=1);

namespace App\Actions\Domains;

use App\Enums\DomainDnsStatus;
use App\Models\Domain;
use App\Notifications\CustomDomainStatusChanged;
use App\Support\Dns\DnsResolver;
use Illuminate\Support\Facades\DB;

/** Needs the restaurant to be active. */
final readonly class VerifyCustomDomain
{
    public function __construct(private DnsResolver $dns) {}

    public function handle(Domain $domain): Domain
    {
        $domain->check_count++;
        $domain->last_checked_at = now();

        return $domain->isVerified() ? $this->recheck($domain) : $this->verify($domain);
    }

    private function verify(Domain $domain): Domain
    {
        $error = match (true) {
            ! $this->provesOwnership($domain) => __('The TXT record was not found yet.'),
            ! $this->pointsHere($domain->domain) => __('The TXT record is correct, but the domain does not point to us yet.'),
            default => null,
        };

        if ($error === null) {
            $error = $this->claim($domain);
        }

        if ($error !== null) {
            $domain->forceFill(['dns_error' => $error])->save();

            return $domain;
        }

        activity('domains')->performedOn($domain)->event('domain.verified')->withProperties(['domain' => $domain->domain])->log('Custom domain verified');
        $domain->tenant->owner?->notify(new CustomDomainStatusChanged($domain->domain, true));

        return $domain;
    }

    /** Marks the domain as ours to serve, or says why another restaurant still holds it. */
    private function claim(Domain $domain): ?string
    {
        return DB::transaction(function () use ($domain): ?string {
            $holder = Domain::withoutTenancy()
                ->where('domain', $domain->domain)
                ->whereNotNull('verified_at')
                ->whereKeyNot($domain->id)
                ->lockForUpdate()
                ->first();

            if ($holder !== null) {
                // Both cannot be right. Whoever still publishes their TXT record keeps it.
                if ($this->provesOwnership($holder)) {
                    return __('This domain is connected to another restaurant. Remove its TXT record first.');
                }

                tenancy()->central(fn () => $this->release($holder, __('The domain was connected to another restaurant.')));
            }

            $domain->forceFill([
                'dns_status' => DomainDnsStatus::Verified, 'dns_error' => null, 'verified_at' => now(), 'failure_count' => 0,
                'is_primary' => ! Domain::query()->where('is_primary', true)->exists(),
            ])->save();

            return null;
        });
    }

    /** A lapsed domain may be bought by someone else, so it must stop serving this restaurant. */
    private function recheck(Domain $domain): Domain
    {
        if ($this->pointsHere($domain->domain)) {
            $domain->forceFill(['failure_count' => 0, 'dns_error' => null])->save();

            return $domain;
        }

        $domain->failure_count++;

        if ($domain->failure_count < (int) config('dinein.dns.max_failures')) {
            $domain->forceFill(['dns_error' => __('The domain did not point to us at the last check.')])->save();

            return $domain;
        }

        $this->release($domain, __('The domain no longer points to us.'));

        return $domain;
    }

    private function release(Domain $domain, string $reason): void
    {
        $domain->forceFill([
            'verified_at' => null, 'is_primary' => false, 'dns_status' => DomainDnsStatus::Failed, 'dns_error' => $reason,
        ])->save();

        activity('domains')->performedOn($domain)->event('domain.released')
            ->withProperties(['domain' => $domain->domain])
            ->tap(function ($activity) use ($domain): void {
                $activity->tenant_id = $domain->tenant_id;
            })->log('Custom domain released');

        $domain->tenant->owner?->notify(new CustomDomainStatusChanged($domain->domain, false, $reason));
    }

    private function provesOwnership(Domain $domain): bool
    {
        return in_array($domain->verification_token, array_map(trim(...), $this->dns->txt($domain->txtName())), true);
    }

    private function pointsHere(string $host): bool
    {
        if (in_array(config('dinein.dns.cname_target'), $this->dns->cname($host), true)) {
            return true;
        }

        $addresses = $this->dns->addresses($host);

        return $addresses !== [] && array_diff($addresses, (array) config('dinein.dns.ips')) === [];
    }
}
