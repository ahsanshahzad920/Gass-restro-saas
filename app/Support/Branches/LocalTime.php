<?php

declare(strict_types=1);

namespace App\Support\Branches;

use App\Models\Branch;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Times are stored in UTC; staff and guests read them in the restaurant's own timezone
 * (main branch, else the restaurant setting). Scoped: remembered for one request or queued job.
 */
final class LocalTime
{
    /** @var array<string, string> */
    private array $zones = [];

    public static function zone(): string
    {
        return app(self::class)->resolve();
    }

    public static function of(?CarbonInterface $at): ?CarbonImmutable
    {
        return $at === null ? null : CarbonImmutable::instance($at)->setTimezone(self::zone());
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::zone());
    }

    private function resolve(): string
    {
        $tenant = tenant();
        $key = (string) ($tenant?->getTenantKey() ?? '');
        if (! isset($this->zones[$key])) {
            $branch = $tenant !== null ? (Branch::query()->where('is_default', true)->value('timezone') ?? Branch::query()->value('timezone')) : null;
            $this->zones[$key] = (string) ($branch ?: $tenant?->getAttribute('timezone') ?: config('app.timezone'));
        }

        return $this->zones[$key];
    }
}
