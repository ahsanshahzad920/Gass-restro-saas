<?php

declare(strict_types=1);

namespace App\Support\Hr;

use App\Models\Hr\Employee;
use App\Models\Hr\Holiday;
use App\Models\Hr\Shift;
use App\Models\Hr\ShiftAssignment;
use Carbon\CarbonImmutable;

/** Whether a given day is a working day for an employee: they have a shift that weekday and it is no holiday. */
final class WorkCalendar
{
    public static function shiftFor(Employee $employee, CarbonImmutable $day): ?Shift
    {
        $iso = $day->isoWeekday();
        $assignment = ShiftAssignment::query()->where('employee_id', $employee->id)
            ->where('effective_from', '<=', $day->toDateString())
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $day->toDateString()))
            ->orderByDesc('effective_from')->get()
            ->first(fn (ShiftAssignment $a): bool => in_array($iso, array_map(intval(...), (array) $a->weekdays), true));

        return $assignment !== null ? Shift::query()->find($assignment->shift_id) : null;
    }

    public static function isHoliday(Employee $employee, CarbonImmutable $day): bool
    {
        return Holiday::query()
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $employee->branch_id))
            ->get()->contains(fn (Holiday $h): bool => $h->recurring_yearly
                ? $h->date->format('m-d') === $day->format('m-d')
                : $h->date->toDateString() === $day->toDateString());
    }

    public static function isWorkingDay(Employee $employee, CarbonImmutable $day): bool
    {
        return self::shiftFor($employee, $day) !== null && ! self::isHoliday($employee, $day);
    }
}
