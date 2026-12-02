<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Models\Activity;

/**
 * Wraps one Platform action (Filament action call). Generic model "created/updated/deleted" audit entries
 * written during it are remembered; if the action also wrote its own specific entry (e.g.
 * "subscription.trial_extended"), the generic duplicates are removed when the action ends.
 */
final class AuditScope
{
    private static bool $active = false;

    private static bool $specific = false;

    /** @var list<int> */
    private static array $generic = [];

    public static function start(): void
    {
        self::$active = true;
        self::$specific = false;
        self::$generic = [];
    }

    public static function active(): bool
    {
        return self::$active;
    }

    /** Called for every audit entry written while an action runs. */
    public static function saw(Activity $activity): void
    {
        if (! self::$active) {
            return;
        }
        if (self::isGeneric((string) $activity->event)) {
            self::$generic[] = (int) $activity->getKey();
        } else {
            self::$specific = true;
        }
    }

    public static function end(): void
    {
        if (self::$active && self::$specific && self::$generic !== []) {
            Activity::query()->whereKey(self::$generic)->delete();
        }
        self::$active = false;
        self::$generic = [];
        self::$specific = false;
    }

    public static function isGeneric(string $event): bool
    {
        return preg_match('/^[a-z_]+\.(created|updated|deleted)$/', $event) === 1;
    }
}
