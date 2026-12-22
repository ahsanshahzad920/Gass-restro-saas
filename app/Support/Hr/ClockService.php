<?php

declare(strict_types=1);

namespace App\Support\Hr;

use App\Models\Hr\ClockEvent;
use App\Models\Hr\Employee;
use App\Models\Hr\Geofence;
use App\Models\User;
use App\Support\Branches\BusinessDay;
use Carbon\CarbonImmutable;

/** Records a clock punch (from POS PIN, web or mobile), checks any geofence, and recomputes the day. */
final class ClockService
{
    public function __construct(private AttendanceEngine $engine) {}

    /** The employee linked to a platform login, if any. */
    public function employeeFor(User $user): ?Employee
    {
        return Employee::query()->where('user_id', $user->id)->first();
    }

    /** Whether the employee's most recent punch today was an "in" (so the next punch is an "out"). */
    public function isClockedIn(Employee $employee): bool
    {
        return ClockEvent::query()->where('employee_id', $employee->id)
            ->orderByDesc('happened_at')->orderByDesc('id')->value('type') === 'in';
    }

    public function punch(Employee $employee, string $type, string $source, ?float $lat = null, ?float $lng = null): ClockEvent
    {
        $within = null;
        if ($source === 'mobile' && $lat !== null && $lng !== null) {
            $within = Geofence::query()->where('branch_id', $employee->branch_id)->where('is_active', true)->get()
                ->contains(fn (Geofence $g): bool => Geofence::distance((float) $g->latitude, (float) $g->longitude, $lat, $lng) <= (float) $g->radius_meters);
        }

        $event = ClockEvent::query()->create([
            'employee_id' => $employee->id, 'branch_id' => $employee->branch_id,
            'type' => $type === 'out' ? 'out' : 'in', 'source' => $source,
            'latitude' => $lat, 'longitude' => $lng, 'within_geofence' => $within, 'happened_at' => now(),
        ]);

        $this->engine->recompute($employee, BusinessDay::of($employee->branch, CarbonImmutable::now())->toDateString());

        return $event;
    }

    /** Punch the opposite of the employee's current state and return the new state label. */
    public function toggle(Employee $employee, string $source): string
    {
        $type = $this->isClockedIn($employee) ? 'out' : 'in';
        $this->punch($employee, $type, $source);

        return $type;
    }
}
