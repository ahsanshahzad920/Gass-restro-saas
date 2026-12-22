<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\Hr\LeaveAccrual;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Accrues leave for every tenant, and on 1 January carries over / expires the previous year's balances. */
#[Signature('hr:leave-accrual')]
#[Description('Run leave accruals, and carryover/expiry at the turn of the year')]
final class RunLeaveAccrual extends Command
{
    public function handle(): int
    {
        $today = CarbonImmutable::now();
        $accrued = $moved = 0;

        Tenant::query()->cursor()->each(function (Tenant $tenant) use ($today, &$accrued, &$moved): void {
            $tenant->run(function () use ($today, &$accrued, &$moved): void {
                $accrual = app(LeaveAccrual::class);
                $accrued += $accrual->accrue($today);
                if ($today->isSameDay($today->startOfYear())) {
                    $moved += $accrual->carryover($today->year - 1);
                }
            });
        });

        $this->components->info("Leave: {$accrued} accruals, {$moved} carryovers.");

        return self::SUCCESS;
    }
}
