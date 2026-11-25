<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Domains\VerifyCustomDomain;
use App\Models\Domain;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class CheckCustomDomain implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $domainId) {}

    public function uniqueId(): string
    {
        return (string) $this->domainId;
    }

    public function handle(VerifyCustomDomain $verify): void
    {
        $domain = Domain::withoutTenancy()->with('tenant')->find($this->domainId);

        // The row may have been removed while the job waited.
        $domain?->tenant?->run(fn () => $verify->handle($domain));
    }
}
