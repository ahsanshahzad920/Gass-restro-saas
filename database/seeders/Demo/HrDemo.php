<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\Branch;
use App\Models\Hr\Department;
use App\Models\Hr\Designation;
use App\Models\Hr\DocumentType;
use App\Models\Hr\Employee;
use App\Models\Hr\Holiday;
use Carbon\CarbonImmutable;

/** HRMS Phase 1 demo: departments, designations, document types, holidays and a few employees. */
final class HrDemo
{
    public static function run(): void
    {
        if (Employee::query()->exists()) {
            return; // already seeded
        }

        foreach (['Passport', 'Visa', 'Employment contract', 'Food safety certificate'] as $type) {
            DocumentType::query()->create(['name' => $type, 'requires_expiry' => $type !== 'Employment contract', 'is_active' => true]);
        }

        $year = CarbonImmutable::now()->year;
        foreach (["New Year's Day" => "{$year}-01-01", 'Australia Day' => "{$year}-01-26", 'Christmas Day' => "{$year}-12-25"] as $name => $date) {
            Holiday::query()->create(['name' => $name, 'date' => $date, 'recurring_yearly' => true]);
        }

        $roles = [
            'Kitchen' => ['Head chef', 'Chef', 'Kitchen hand'],
            'Front of house' => ['Floor manager', 'Waiter', 'Cashier'],
            'Management' => ['General manager'],
        ];
        $types = ['full_time', 'full_time', 'part_time', 'casual'];
        $n = 0;

        foreach (Branch::query()->get() as $branch) {
            $managerId = null;
            foreach ($roles as $deptName => $titles) {
                $dept = Department::query()->create(['branch_id' => $branch->id, 'name' => $deptName, 'is_active' => true]);
                foreach ($titles as $title) {
                    $desig = Designation::query()->create(['branch_id' => $branch->id, 'department_id' => $dept->id, 'name' => $title, 'is_active' => true]);
                    $employee = Employee::query()->create([
                        'code' => Employee::nextCode(),
                        'branch_id' => $branch->id, 'department_id' => $dept->id, 'designation_id' => $desig->id,
                        'manager_id' => $managerId,
                        'name' => fake()->name(),
                        'email' => fake()->unique()->safeEmail(),
                        'phone' => fake()->numerify('04## ### ###'),
                        'employment_type' => $types[$n % count($types)],
                        'hire_date' => CarbonImmutable::now()->subMonths(fake()->numberBetween(1, 48))->toDateString(),
                        'is_active' => true,
                    ]);
                    if ($title === 'General manager') {
                        $managerId = $employee->id;
                    }
                    $n++;
                }
            }
        }
    }
}
