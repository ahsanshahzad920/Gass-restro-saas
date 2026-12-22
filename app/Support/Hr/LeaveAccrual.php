<?php

declare(strict_types=1);

namespace App\Support\Hr;

use App\Models\Hr\BalanceTransaction;
use App\Models\Hr\Employee;
use App\Models\Hr\LeaveBalance;
use App\Models\Hr\LeavePolicy;
use Carbon\CarbonImmutable;

/** Runs leave accruals and the year-end carryover/expiry. Idempotent: a period is never accrued twice. */
final class LeaveAccrual
{
    public function __construct(private Balances $balances) {}

    /** Accrue one period for monthly/yearly policies as of the given date. Returns transactions made. */
    public function accrue(?CarbonImmutable $asOf = null): int
    {
        $asOf ??= CarbonImmutable::now();
        $made = 0;

        foreach (LeavePolicy::query()->where('is_active', true)->whereIn('accrual', ['monthly', 'yearly'])
            ->where('days_per_period', '>', 0)
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', $asOf->toDateString()))
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $asOf->toDateString()))
            ->with('leaveType')->get() as $policy) {
            if ($policy->accrual === 'yearly' && ! $asOf->isSameDay($asOf->startOfYear())) {
                // yearly accrual only lands on 1 Jan unless called explicitly for that date
            }
            $period = $policy->accrual === 'monthly' ? $asOf->format('Y-m') : (string) $asOf->year;
            $note = "accrual {$period}";

            foreach ($this->employeesFor($policy, $asOf) as $employee) {
                $year = $asOf->year;
                if ($this->alreadyDone($employee, $policy, $year, $note)) {
                    continue;
                }
                $days = (float) $policy->days_per_period;
                if ($policy->max_balance_days !== null) {
                    $days = max(0, min($days, (float) $policy->max_balance_days - $this->balances->current($employee, $policy->leaveType, $year)));
                }
                if ($days > 0) {
                    $this->balances->apply($employee, $policy->leaveType, $year, 'accrual', $days, $note);
                    $made++;
                }
            }
        }

        return $made;
    }

    /** Move each balance's carryover into next year (capped) and expire the remainder. */
    public function carryover(int $fromYear): int
    {
        $toYear = $fromYear + 1;
        $moved = 0;

        foreach (LeavePolicy::query()->where('is_active', true)->where('carryover_enabled', true)->with('leaveType')->get() as $policy) {
            $balances = LeaveBalance::query()->where('leave_type_id', $policy->leave_type_id)->where('year', $fromYear)->where('balance_days', '>', 0)->with('employee')->get();
            foreach ($balances as $balance) {
                if ($balance->employee === null || $this->balances->current($balance->employee, $policy->leaveType, $toYear) > 0) {
                    continue; // already carried over (next year already seeded)
                }
                $remaining = (float) $balance->balance_days;
                $carry = $policy->carryover_max_days !== null ? min($remaining, (float) $policy->carryover_max_days) : $remaining;
                $expire = round($remaining - $carry, 2);

                if ($expire > 0) {
                    $this->balances->apply($balance->employee, $policy->leaveType, $fromYear, 'expiry', -$expire, "expiry {$fromYear}");
                }
                if ($carry > 0) {
                    $this->balances->apply($balance->employee, $policy->leaveType, $toYear, 'carryover', $carry, "carryover {$fromYear}");
                    $moved++;
                }
            }
        }

        return $moved;
    }

    /** @return \Illuminate\Support\Collection<int, Employee> */
    private function employeesFor(LeavePolicy $policy, CarbonImmutable $asOf): \Illuminate\Support\Collection
    {
        return Employee::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('hire_date')->orWhere('hire_date', '<=', $asOf->toDateString()))
            ->when($policy->branch_id !== null, fn ($q) => $q->where('branch_id', $policy->branch_id))
            ->when($policy->employment_type !== null, fn ($q) => $q->where('employment_type', $policy->employment_type))
            ->get();
    }

    private function alreadyDone(Employee $employee, LeavePolicy $policy, int $year, string $note): bool
    {
        $balanceId = LeaveBalance::query()->where('employee_id', $employee->id)->where('leave_type_id', $policy->leave_type_id)->where('year', $year)->value('id');

        return $balanceId !== null && BalanceTransaction::query()->where('leave_balance_id', $balanceId)->where('note', $note)->exists();
    }
}
