<?php

declare(strict_types=1);

namespace App\Filament\Restaurant;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for restaurant screens. Our TenantScope already limits every query, so Filament's own
 * tenant scoping is off. Every action asks for "<permission>.<ability>" in the restaurant's team.
 */
abstract class RestaurantResource extends Resource
{
    protected static bool $isScopedToTenant = false;

    protected static string $permission;

    public static function allowed(string $ability): bool
    {
        return auth()->user()?->can(static::$permission.'.'.$ability) ?? false;
    }

    public static function canViewAny(): bool
    {
        return static::allowed('viewAny');
    }

    public static function canView(Model $record): bool
    {
        return static::allowed('view');
    }

    public static function canCreate(): bool
    {
        return static::allowed('create');
    }

    public static function canEdit(Model $record): bool
    {
        return static::allowed('update');
    }

    public static function canDelete(Model $record): bool
    {
        return static::allowed('delete');
    }

    public static function canDeleteAny(): bool
    {
        return static::allowed('delete');
    }

    public static function canRestore(Model $record): bool
    {
        return static::allowed('restore');
    }

    public static function canForceDelete(Model $record): bool
    {
        return false;
    }
}
