<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Models\Domain;
use App\Models\Tenant;

/** Turns a request host into a restaurant. */
final class HostResolver
{
    public function isCentral(string $host): bool
    {
        return $this->normalise($host) === config('dinein.central_domain');
    }

    /** Whether a host belongs to the platform itself, so nobody may claim it as a custom domain. */
    public function isPlatformHost(string $host): bool
    {
        $host = $this->normalise($host);
        $central = (string) config('dinein.central_domain');

        return $host === $central || str_ends_with($host, '.'.$central) || $host === config('dinein.dns.cname_target');
    }

    public function resolve(string $host): ?Tenant
    {
        $host = $this->normalise($host);
        $suffix = '.'.config('dinein.central_domain');

        if (str_ends_with($host, $suffix)) {
            $slug = substr($host, 0, -strlen($suffix));

            return str_contains($slug, '.') ? null : Tenant::query()->where('slug', $slug)->first();
        }

        return Domain::withoutTenancy()
            ->with('tenant')
            ->where('domain', $host)
            ->whereNotNull('verified_at')
            ->first()
            ?->tenant;
    }

    private function normalise(string $host): string
    {
        return strtolower(rtrim($host, '.'));
    }
}
