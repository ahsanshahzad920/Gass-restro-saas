<?php

declare(strict_types=1);

namespace App\Filament\Platform\Concerns;

/**
 * For Platform pages (canAccess) and widgets (canView): the class sets $permission, e.g. "reports.view".
 * Filament refuses the page with 403 when canAccess() is false, so hiding and blocking are the same check.
 */
trait HasPlatformPermission
{
    public static function permissionKey(): ?string
    {
        return static::$permission ?? null;
    }

    public static function canAccess(): bool
    {
        return static::permissionKey() === null || (auth()->user()?->canPlatform((string) static::permissionKey()) ?? false);
    }

    public static function canView(): bool
    {
        return static::canAccess();
    }
}
