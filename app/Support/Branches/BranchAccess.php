<?php

declare(strict_types=1);

namespace App\Support\Branches;

use App\Enums\TenantRole;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Which branches a person may work in, inside the current restaurant.
 *
 * Owners and managers with no list see every branch. Everyone else sees only their list,
 * or their home branch, or the default branch, in that order.
 */
final class BranchAccess
{
    /** @return Collection<int, Branch> */
    public function for(User $user): Collection
    {
        $membership = Membership::query()->with('branches')->where('user_id', $user->id)->first();

        if ($membership === null) {
            return new Collection;
        }

        $active = Branch::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get();

        if ($membership->branches->isNotEmpty()) {
            $allowed = $membership->branches->modelKeys();

            return $active->whereIn('id', $allowed)->values();
        }

        if ($user->hasAnyRole([TenantRole::Owner->value, TenantRole::Manager->value])) {
            return $active;
        }

        $home = $membership->branch_id ?? $active->firstWhere('is_default', true)?->id;

        return $active->where('id', $home)->values();
    }

    public function allows(User $user, Branch $branch): bool
    {
        return $this->for($user)->contains('id', $branch->id);
    }

    /**
     * Limit a person to some branches. An empty list gives owners and managers every branch.
     *
     * @param  list<int>  $branchIds
     */
    public function limit(Membership $membership, array $branchIds): void
    {
        $existing = Branch::query()->whereKey($branchIds)->pluck('id')->all();

        $membership->branches()->sync(array_fill_keys($existing, ['tenant_id' => $membership->tenant_id]));
    }
}
