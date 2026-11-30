<?php

declare(strict_types=1);

namespace App\Support\Branches;

use App\Models\Branch;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The trading day a moment belongs to, in the branch's own timezone.
 * With a 04:00 cutoff, an order at 01:30 on Saturday counts for Friday.
 * Order numbers, daily finances and reports all use this.
 */
final class BusinessDay
{
    public static function of(Branch $branch, ?CarbonInterface $at = null): CarbonImmutable
    {
        [$hours, $minutes] = array_map(intval(...), explode(':', $branch->business_day_cutoff ?? '04:00'));

        return CarbonImmutable::instance($at ?? now())
            ->setTimezone(self::timezone($branch))
            ->subHours($hours)
            ->subMinutes($minutes)
            ->startOfDay();
    }

    public static function timezone(Branch $branch): string
    {
        return $branch->timezone ?? tenant()->timezone ?? 'UTC';
    }
}
