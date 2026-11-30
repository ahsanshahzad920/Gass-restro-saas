<?php

declare(strict_types=1);

namespace App\Support\Branches;

use App\Models\Branch;
use App\Models\User;

/**
 * The branch a person is working in. Kept in the session per restaurant,
 * and checked against their access every time it is read.
 */
final class CurrentBranch
{
    private ?Branch $branch = null;

    public function __construct(private readonly BranchAccess $access) {}

    public function get(User $user): ?Branch
    {
        if ($this->branch !== null) {
            return $this->branch;
        }

        $allowed = $this->access->for($user);
        $chosen = session($this->key());

        return $this->branch = $allowed->firstWhere('id', $chosen) ?? $allowed->first();
    }

    public function switch(User $user, Branch $branch): void
    {
        abort_unless($this->access->allows($user, $branch), 403);

        session([$this->key() => $branch->id]);
        $this->branch = $branch;
    }

    /**
     * Branch ids for the dashboard and reports. "All" means every branch this person may see.
     *
     * @return list<int>
     */
    public function ids(User $user, bool $all): array
    {
        if ($all) {
            $branches = $this->access->for($user)->pluck('id');

            return array_values(array_map(intval(...), $branches->all()));
        }

        $branch = $this->get($user);

        return $branch === null ? [] : [$branch->id];
    }

    private function key(): string
    {
        return 'branch.'.tenant()?->getTenantKey();
    }
}
