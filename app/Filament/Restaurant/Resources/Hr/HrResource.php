<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\RestaurantResource;
use Illuminate\Database\Eloquent\Builder;

/**
 * Base for every HR screen: lives in the HR add-on module, groups under "HR" in the nav, and maps
 * Filament's abilities (viewAny, create…) to this resource's HRMS permission names. It also scopes
 * rows to the user's branch(es) unless they hold the resource's ".all_branches" permission.
 */
abstract class HrResource extends RestaurantResource
{
    protected static ?string $module = 'hr';

    protected static string|\UnitEnum|null $navigationGroup = 'HR';

    /** @var array<string, string> Filament ability => permission suffix (e.g. 'viewAny' => 'view'). */
    protected static array $abilities = [];

    public static function allowed(string $ability): bool
    {
        $suffix = static::$abilities[$ability] ?? $ability;

        return static::moduleOn('hr') && (auth()->user()?->can(static::$permission.'.'.$suffix) ?? false);
    }

    /**
     * Branch ids the current user may see. null = every branch (owner, or anyone with ".all_branches",
     * or a membership with no branch assigned = tenant-wide). A membership scoped to one or more
     * branches sees only those.
     */
    public static function visibleBranchIds(): ?array
    {
        $user = auth()->user();
        if ($user === null || $user->can(static::$permission.'.all_branches')) {
            return null;
        }

        $membership = \App\Models\Membership::query()->with('branches')->where('user_id', $user->id)->where('status', 'active')->first();
        if ($membership === null) {
            return [];
        }

        $ids = $membership->branches->pluck('id')->push($membership->branch_id)->filter()->unique()->values()->all();

        return $ids === [] ? null : $ids;
    }

    /** Apply branch scoping to any HR query that has a branch_id column. */
    public static function scopeToBranches(Builder $query): Builder
    {
        $ids = static::visibleBranchIds();

        return $ids === null ? $query : $query->whereIn('branch_id', $ids);
    }
}
