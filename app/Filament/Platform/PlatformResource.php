<?php

declare(strict_types=1);

namespace App\Filament\Platform;

use BackedEnum;
use Filament\Resources\Resource;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Platform panel resources. Each declares its permission module and the abilities it uses; every Filament
 * check (navigation, pages, create/edit/delete actions, also when called directly) goes through can(),
 * which asks for "platform.{module}.{ability}". $abilityMap sends an ability to another permission,
 * e.g. coupons: create/update/delete → coupons.manage.
 */
abstract class PlatformResource extends Resource
{
    protected static string $permissionModule = 'settings';

    /** @var list<string> */
    protected static array $permissionAbilities = ['view_any', 'view', 'create', 'update', 'delete'];

    /** @var array<string, string> */
    protected static array $abilityMap = [];

    public static function permissionModule(): string
    {
        return static::$permissionModule;
    }

    /** @return list<string> */
    public static function permissionAbilities(): array
    {
        return static::$permissionAbilities;
    }

    public static function allowed(string $ability): bool
    {
        return auth()->user()?->canPlatform(str_contains($ability, '.') ? $ability : static::$permissionModule.'.'.$ability) ?? false;
    }

    /** Filament asks this for every page and action (navigation, list, create, edit, delete, also when called directly). */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        return static::can($action, $record) ? Response::allow() : Response::deny(__('You do not have permission to do this.'));
    }

    public static function can(UnitEnum|string $action, ?Model $record = null): bool
    {
        $action = $action instanceof BackedEnum ? (string) $action->value : ($action instanceof UnitEnum ? $action->name : $action);
        $ability = match ($action) {
            'viewAny' => 'view_any',
            'view' => 'view',
            'create', 'replicate' => 'create',
            'delete', 'deleteAny' => 'delete',
            'restore', 'restoreAny' => 'restore',
            'forceDelete', 'forceDeleteAny' => 'force_delete',
            default => 'update',
        };
        if (isset(static::$abilityMap[$ability])) {
            return static::allowed(static::$abilityMap[$ability]);
        }
        if ($ability === 'view' && ! in_array('view', static::$permissionAbilities, true)) {
            $ability = 'view_any';
        }

        return in_array($ability, static::$permissionAbilities, true) && static::allowed($ability);
    }
}
