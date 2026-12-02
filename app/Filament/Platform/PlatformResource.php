<?php

declare(strict_types=1);

namespace App\Filament\Platform;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Platform panel resources: visible to the platform roles whose areas include static::$area (User::PLATFORM_AREAS). */
abstract class PlatformResource extends Resource
{
    protected static string $area = 'settings';

    public static function can(UnitEnum|string $action, ?Model $record = null): bool
    {
        return auth()->user()?->canPlatform(static::$area) ?? false;
    }
}
