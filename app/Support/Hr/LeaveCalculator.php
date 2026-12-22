<?php

declare(strict_types=1);

namespace App\Support\Hr;

use App\Models\Hr\Employee;
use App\Models\Hr\LeaveRequest;
use App\Models\Hr\LeaveType;
use App\Support\Branches\BusinessDay;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Works out the effective days of a leave request, skipping holidays and the employee's non-working days. */
final class LeaveCalculator
{
    /** Standard hours in a working day, used to convert hour-unit leave into days. */
    public const HOURS_PER_DAY = 8;

    public function effectiveDays(Employee $employee, LeaveType $type, CarbonInterface|string $start, CarbonInterface|string $end, bool $startHalf = false, bool $endHalf = false, ?float $hours = null): float
    {
        if ($type->unit === 'hour') {
            return round((float) ($hours ?? 0) / self::HOURS_PER_DAY, 2);
        }

        $tz = BusinessDay::timezone($employee->loadMissing('branch')->branch);
        $from = CarbonImmutable::parse((string) $start, $tz)->startOfDay();
        $to = CarbonImmutable::parse((string) $end, $tz)->startOfDay();
        $perDay = $type->unit === 'half_day' ? 0.5 : 1.0;

        $days = 0.0;
        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            if (WorkCalendar::isWorkingDay($employee, $day)) {
                $days += $perDay;
            }
        }

        // A half day at either end only counts when that end is itself a working day.
        if ($startHalf && WorkCalendar::isWorkingDay($employee, $from)) {
            $days -= 0.5;
        }
        if ($endHalf && ! $from->equalTo($to) && WorkCalendar::isWorkingDay($employee, $to)) {
            $days -= 0.5;
        }

        return max(0.0, round($days, 2));
    }

    public function forRequest(LeaveRequest $request): float
    {
        return $this->effectiveDays(
            $request->employee, $request->leaveType, $request->start_date, $request->end_date,
            (bool) $request->start_half, (bool) $request->end_half, $request->hours !== null ? (float) $request->hours : null,
        );
    }
}
