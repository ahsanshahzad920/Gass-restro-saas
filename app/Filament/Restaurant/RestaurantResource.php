<?php

declare(strict_types=1);

namespace App\Filament\Restaurant;

use App\Models\Tenant;
use App\Support\Modules\TenantModules;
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

    /** The module this screen belongs to. Null for core screens. */
    protected static ?string $module = null;

    public static function allowed(string $ability): bool
    {
        return static::moduleOn(static::$module) && (auth()->user()?->can(static::$permission.'.'.$ability) ?? false);
    }

    public static function moduleOn(?string $module): bool
    {
        $tenant = tenant();

        $on = $module === null || ($tenant instanceof Tenant && app(TenantModules::class)->enabled($tenant, $module));
        if (! $on) {
            // Lets a 403 explain "not in your plan" with an upgrade link instead of a bare error.
            request()->attributes->set('module_off', $module);
        }

        return $on;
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
