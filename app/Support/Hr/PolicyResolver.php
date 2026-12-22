<?php

declare(strict_types=1);

namespace App\Support\Hr;

use App\Models\Hr\AttendancePolicy;
use App\Models\Hr\Employee;
use Carbon\CarbonInterface;

/**
 * Picks the attendance policy that applies to an employee on a date: the most specific scope
 * (employee > department > branch > global), then the highest priority, among active policies whose
 * effective window covers the date. Falls back to sensible defaults when none is configured.
 */
final class PolicyResolver
{
    private const SCOPE_RANK = ['employee' => 3, 'department' => 2, 'branch' => 1, 'global' => 0];

    public function for(Employee $employee, CarbonInterface $date): AttendancePolicy
    {
        $day = $date->toDateString();

        $match = AttendancePolicy::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', $day))
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $day))
            ->get()
            ->filter(fn (AttendancePolicy $p): bool => match ($p->scope) {
                'employee' => $p->employee_id === $employee->id,
                'department' => $p->department_id !== null && $p->department_id === $employee->department_id,
                'branch' => $p->branch_id === $employee->branch_id,
                default => true,
            })
            ->sortByDesc(fn (AttendancePolicy $p): int => self::SCOPE_RANK[$p->scope] * 1000 + (int) $p->priority)
            ->first();

        return $match ?? new AttendancePolicy([
            'name' => 'Default', 'scope' => 'global', 'rounding_type' => 'none', 'rounding_minutes' => 5,
            'grace_minutes' => 5, 'mandatory_break_after_minutes' => null, 'mandatory_break_minutes' => 0,
            'overtime_enabled' => true, 'overtime_requires_approval' => true, 'overtime_rounding_minutes' => 15,
            'daily_overtime_after_minutes' => 480, 'multiplier_normal' => 1, 'multiplier_holiday' => 2, 'is_active' => true,
        ]);
    }
}
