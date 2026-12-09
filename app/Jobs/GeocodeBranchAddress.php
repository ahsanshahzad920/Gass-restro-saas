<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Branches\GeocodeBranch;
use App\Models\Branch;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Looks up a branch address after it is saved, off the request. */
final class GeocodeBranchAddress implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 30;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $branchId, public readonly bool $force = false) {}

    public function uniqueId(): string
    {
        return (string) $this->branchId;
    }

    public function handle(GeocodeBranch $geocode): void
    {
        $branch = Branch::withoutTenancy()->with('tenant')->find($this->branchId);

        // The branch may have been removed while the job waited.
        $branch?->tenant?->run(fn () => $geocode->handle($branch, $this->force));
    }
}
