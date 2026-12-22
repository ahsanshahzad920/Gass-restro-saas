<?php

declare(strict_types=1);

namespace App\Support\Hr;

use App\Models\Hr\Attendance;
use App\Models\Hr\ClockEvent;
use App\Models\Hr\Employee;
use App\Models\Hr\Holiday;
use App\Models\Hr\OvertimeRequest;
use App\Models\Hr\Shift;
use App\Models\Hr\ShiftAssignment;
use App\Support\Branches\BusinessDay;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Turns raw clock events into one attendance record per employee per work date, applying the shift and
 * the resolved attendance policy. Pure derivation: re-running after any change reproduces the record.
 * All reasoning is done in the branch timezone; events are stored in UTC.
 */
final class AttendanceEngine
{
    /** Recompute (and store) a day's attendance. Returns null when there is nothing to record. */
    public function recompute(Employee $employee, CarbonInterface|string $date): ?Attendance
    {
        $tz = BusinessDay::timezone($employee->loadMissing('branch')->branch);
        $day = CarbonImmutable::parse((string) $date, $tz)->startOfDay();
        $shift = $this->shiftFor($employee, $day);
        $policy = app(PolicyResolver::class)->for($employee, $day);

        $windowEnd = $day->addDay()->addHours($shift?->is_overnight ? 12 : 0);
        $events = ClockEvent::query()->where('employee_id', $employee->id)
            ->whereBetween('happened_at', [$day->utc(), $windowEnd->utc()])->orderBy('happened_at')->get();

        $worked = 0;
        $firstIn = $lastOut = $openIn = null;
        foreach ($events as $event) {
            $at = CarbonImmutable::parse($event->happened_at)->setTimezone($tz);
            if ($event->type === 'in') {
                $openIn ??= $at;
                $firstIn ??= $at;
            } elseif ($openIn !== null) {
                $worked += intdiv($at->getTimestamp() - $openIn->getTimestamp(), 60);
                $openIn = null;
                $lastOut = $at;
            } else {
                $lastOut = $at;
            }
        }

        $holiday = $this->isHoliday($employee, $day);
        if ($shift === null && $firstIn === null && ! $holiday) {
            return null;
        }

        if ($policy->mandatory_break_after_minutes !== null && $worked > (int) $policy->mandatory_break_after_minutes) {
            $worked = max(0, $worked - (int) $policy->mandatory_break_minutes);
        }
        $worked = $this->round($worked, (string) $policy->rounding_type, (int) $policy->rounding_minutes);

        $late = $early = 0;
        if ($shift !== null && $firstIn !== null) {
            $start = $day->setTimeFromTimeString(substr((string) $shift->start_time, 0, 5));
            $end = $day->setTimeFromTimeString(substr((string) $shift->end_time, 0, 5));
            if ($shift->is_overnight) {
                $end = $end->addDay();
            }
            $late = max(0, intdiv($firstIn->getTimestamp() - $start->getTimestamp(), 60) - (int) $policy->grace_minutes);
            if ($lastOut !== null) {
                $early = max(0, intdiv($end->getTimestamp() - $lastOut->getTimestamp(), 60) - (int) $policy->grace_minutes);
            }
        }

        $overtime = 0;
        if ($policy->overtime_enabled && $worked > (int) $policy->daily_overtime_after_minutes) {
            $overtime = $this->round($worked - (int) $policy->daily_overtime_after_minutes, 'nearest', max(1, (int) $policy->overtime_rounding_minutes));
        }

        $status = match (true) {
            $holiday => 'holiday',
            $firstIn === null => 'absent',
            $shift !== null && $worked > 0 && $worked < intdiv($shift->minutes(), 2) => 'half_day',
            $late > 0 => 'late',
            default => 'present',
        };

        $attendance = Attendance::query()->updateOrCreate(
            ['employee_id' => $employee->id, 'work_date' => $day->toDateString()],
            [
                'branch_id' => $shift?->branch_id ?? $employee->branch_id,
                'shift_id' => $shift?->id,
                'status' => $status,
                'worked_minutes' => $worked,
                'late_minutes' => $late,
                'early_leave_minutes' => $early,
                'overtime_minutes' => $overtime,
                'first_in' => $firstIn?->utc(),
                'last_out' => $lastOut?->utc(),
            ],
        );

        // Overtime that needs sign-off becomes a request (once) rather than silently counting.
        if ($overtime > 0 && $policy->overtime_requires_approval) {
            OvertimeRequest::query()->firstOrCreate(
                ['employee_id' => $employee->id, 'work_date' => $day->toDateString()],
                ['attendance_id' => $attendance->id, 'requested_minutes' => $overtime, 'status' => 'requested'],
            );
        }

        return $attendance;
    }

    private function shiftFor(Employee $employee, CarbonImmutable $day): ?Shift
    {
        $iso = $day->isoWeekday();
        $assignment = ShiftAssignment::query()->where('employee_id', $employee->id)
            ->where('effective_from', '<=', $day->toDateString())
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $day->toDateString()))
            ->orderByDesc('effective_from')->get()
            ->first(fn (ShiftAssignment $a): bool => in_array($iso, array_map(intval(...), (array) $a->weekdays), true));

        return $assignment !== null ? Shift::query()->find($assignment->shift_id) : null;
    }

    private function isHoliday(Employee $employee, CarbonImmutable $day): bool
    {
        return Holiday::query()
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $employee->branch_id))
            ->get()->contains(fn (Holiday $h): bool => $h->recurring_yearly
                ? $h->date->format('m-d') === $day->format('m-d')
                : $h->date->toDateString() === $day->toDateString());
    }

    private function round(int $minutes, string $type, int $step): int
    {
        if ($step <= 0 || $type === 'none') {
            return $minutes;
        }

        return match ($type) {
            'up' => (int) (ceil($minutes / $step) * $step),
            'down' => (int) (floor($minutes / $step) * $step),
            default => (int) (round($minutes / $step) * $step),
        };
    }
}
