<?php

declare(strict_types=1);

namespace App\Observers;

use App\Actions\Branches\GeocodeBranch;
use App\Jobs\GeocodeBranchAddress;
use App\Models\Branch;

/**
 * An owner types an address, not coordinates. Whenever the address changes, the branch is looked up
 * again in the background so the website can show a map. Coordinates the owner set by hand are left
 * alone: the job only fills in a branch that has none.
 */
class BranchObserver
{
    public function created(Branch $branch): void
    {
        $this->place($branch);
    }

    public function updated(Branch $branch): void
    {
        $moved = $branch->wasChanged(['address_line1', 'city', 'region', 'postal_code', 'country_code']);

        // A move needs a fresh lookup even though the old coordinates are still there.
        if ($moved) {
            GeocodeBranchAddress::dispatch($branch->id, force: true)->afterCommit();

            return;
        }

        $this->place($branch);
    }

    private function place(Branch $branch): void
    {
        if (! app(GeocodeBranch::class)->placed($branch) && app(GeocodeBranch::class)->address($branch) !== null) {
            GeocodeBranchAddress::dispatch($branch->id)->afterCommit();
        }
    }
}
