<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\Branch;
use App\Models\Hr\Department;
use App\Models\Hr\Designation;
use App\Models\Hr\DocumentType;
use App\Models\Hr\ClockEvent;
use App\Models\Hr\Employee;
use App\Models\Hr\Holiday;
use App\Models\Hr\Shift;
use App\Models\Hr\ShiftAssignment;
use App\Support\Hr\AttendanceEngine;
use Carbon\CarbonImmutable;

/** HRMS Phase 1 demo: departments, designations, document types, holidays and a few employees. */
final class HrDemo
{
    public static function run(): void
    {
        if (! Employee::query()->exists()) {
            self::organisation();
        }
        if (! Shift::query()->exists()) {
            self::shiftsAndAttendance();
        }
        if (! \App\Models\Hr\LeaveType::query()->exists()) {
            self::leave();
        }
        if (! \App\Models\Hr\PayComponent::query()->exists()) {
            self::payroll();
        }
        if (! \App\Models\Hr\GratuityPolicy::query()->exists()) {
            self::gratuities();
        }
    }

    /** A tip pool policy and an approved batch collecting last month's POS tips, split by hours. */
    private static function gratuities(): void
    {
        $gratuities = app(\App\Support\Hr\Gratuities::class);
        $month = CarbonImmutable::now()->subMonth();

        foreach (Branch::query()->get() as $branch) {
            $policy = \App\Models\Hr\GratuityPolicy::query()->create(['name' => 'Tip pool', 'branch_id' => $branch->id, 'split_by' => 'hours', 'is_active' => true]);
            $batch = \App\Models\Hr\GratuityBatch::query()->create([
                'branch_id' => $branch->id, 'gratuity_policy_id' => $policy->id,
                'start_date' => $month->startOfMonth()->toDateString(), 'end_date' => $month->endOfMonth()->toDateString(), 'status' => 'collected',
            ]);
            $gratuities->collect($batch);
            if ($batch->fresh()->collected_minor > 0) {
                $gratuities->approve($batch->fresh());
            }
        }
    }

    /** Pay components, a structure, salary profiles, tax/SS policies and one calculated payroll run. */
    private static function payroll(): void
    {
        $allowance = \App\Models\Hr\PayComponent::query()->create(['code' => 'ALLOW', 'name' => 'Allowance', 'type' => 'earning', 'tax_effect' => 'taxable', 'calculation' => 'fixed', 'amount_minor' => 30000]);
        $overtime = \App\Models\Hr\PayComponent::query()->create(['code' => 'OT', 'name' => 'Overtime', 'type' => 'earning', 'tax_effect' => 'taxable', 'calculation' => 'overtime', 'rate' => 1.5]);
        $structure = \App\Models\Hr\SalaryStructure::query()->create(['name' => 'Standard', 'is_active' => true, 'components' => [['component_id' => $allowance->id], ['component_id' => $overtime->id]]]);

        \App\Models\Hr\TaxPolicy::query()->create(['name' => 'PAYE', 'mode' => 'monthly', 'is_active' => true, 'brackets' => [['from_minor' => 0, 'to_minor' => 180000, 'rate' => 0], ['from_minor' => 180000, 'to_minor' => 500000, 'rate' => 19], ['from_minor' => 500000, 'to_minor' => null, 'rate' => 32]]]);
        \App\Models\Hr\SocialSecurityPolicy::query()->create(['name' => 'Super', 'employee_rate' => 0, 'employer_rate' => 11.5, 'base_source' => 'gross', 'is_active' => true]);

        foreach (Employee::query()->get() as $employee) {
            \App\Models\Hr\SalaryProfile::query()->create([
                'employee_id' => $employee->id, 'salary_structure_id' => $structure->id,
                'base_salary_minor' => fake()->numberBetween(320, 620) * 1000, 'pay_type' => 'monthly',
                'effective_from' => CarbonImmutable::now()->subMonths(3)->toDateString(),
            ]);
        }

        $service = app(\App\Support\Hr\PayrollService::class);
        $month = CarbonImmutable::now()->subMonth();
        foreach (Branch::query()->get() as $branch) {
            $period = \App\Models\Hr\PayrollPeriod::query()->create([
                'branch_id' => $branch->id, 'name' => $month->isoFormat('MMMM YYYY'),
                'start_date' => $month->startOfMonth()->toDateString(), 'end_date' => $month->endOfMonth()->toDateString(),
            ]);
            $run = \App\Models\Hr\PayrollRun::query()->create(['payroll_period_id' => $period->id, 'branch_id' => $branch->id, 'status' => 'draft']);
            $service->generate($run); // leaves it "calculated"
            // Last month's run is a settled one: approve, lock and pay, so payslips are "paid" and
            // show up in each employee's self-service.
            $service->approve($run);
            $service->lock($run);
            $service->pay($run, 'bank', 'DEMO-'.$branch->id);
        }
    }

    /** Leave types, a policy, balances and requests in each state. */
    private static function leave(): void
    {
        $annual = \App\Models\Hr\LeaveType::query()->create(['code' => 'ANNUAL', 'name' => 'Annual leave', 'unit' => 'day', 'is_paid' => true, 'deducts_balance' => true, 'requires_approval' => true]);
        \App\Models\Hr\LeaveType::query()->create(['code' => 'SICK', 'name' => 'Sick leave', 'unit' => 'day', 'is_paid' => true, 'deducts_balance' => true, 'requires_approval' => true, 'requires_attachment' => true]);
        \App\Models\Hr\LeaveType::query()->create(['code' => 'UNPAID', 'name' => 'Unpaid leave', 'unit' => 'day', 'is_paid' => false, 'deducts_balance' => false, 'requires_approval' => true]);
        \App\Models\Hr\LeavePolicy::query()->create(['leave_type_id' => $annual->id, 'accrual' => 'yearly', 'days_per_period' => 20, 'max_balance_days' => 30, 'carryover_enabled' => true, 'carryover_max_days' => 5, 'allow_negative_balance' => false, 'is_active' => true]);

        $balances = app(\App\Support\Hr\Balances::class);
        $service = app(\App\Support\Hr\LeaveService::class);

        // Every employee gets an opening annual balance for this year and next (so a request landing
        // in January still has balance), and linked staff can see theirs in self-service.
        foreach (Employee::query()->get() as $employee) {
            foreach ([CarbonImmutable::now()->year, CarbonImmutable::now()->year + 1] as $year) {
                if ((float) $balances->current($employee, $annual, $year) === 0.0) {
                    $balances->apply($employee, $annual, $year, 'accrual', 20, 'Opening balance');
                }
            }
        }

        $employees = Employee::query()->limit(6)->get();
        $states = ['draft', 'submitted', 'approved', 'rejected', 'cancelled'];

        foreach ($employees as $i => $employee) {
            $start = CarbonImmutable::now()->addDays(7 + $i * 3)->next(CarbonImmutable::MONDAY);
            $request = \App\Models\Hr\LeaveRequest::query()->create([
                'employee_id' => $employee->id, 'leave_type_id' => $annual->id,
                'start_date' => $start->toDateString(), 'end_date' => $start->addDays(2)->toDateString(),
                'reason' => 'Family time', 'status' => 'draft',
            ]);
            $state = $states[$i % count($states)];
            if ($state !== 'draft') {
                $service->submit($request);
            }
            match ($state) {
                'approved' => $service->approve($request->fresh()),
                'rejected' => $service->reject($request->fresh(), 'Short-staffed that week'),
                'cancelled' => $service->cancel($request->fresh(), 'Plans changed'),
                default => null,
            };
        }
    }

    private static function organisation(): void
    {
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
        // On the default branch, link these roles to the existing Baobab demo logins so
        // self-service and clock-in can be demoed straight away (matched by the user's email).
        $logins = [
            'General manager' => 'owner@example.com',
            'Floor manager' => 'manager@example.com',
            'Cashier' => 'cashier@example.com',
            'Waiter' => 'waiter@example.com',
            'Head chef' => 'kitchen@example.com',
        ];
        $streets = ['Brunswick St', 'Gertrude St', 'Smith St', 'Johnston St', 'Nicholson St', 'Rae St'];
        $n = 0;

        foreach (Branch::query()->orderByDesc('is_default')->get() as $branch) {
            $managerId = null;
            foreach ($roles as $deptName => $titles) {
                $dept = Department::query()->create(['branch_id' => $branch->id, 'name' => $deptName, 'is_active' => true]);
                foreach ($titles as $title) {
                    $desig = Designation::query()->create(['branch_id' => $branch->id, 'department_id' => $dept->id, 'name' => $title, 'is_active' => true]);

                    // Realistic details: a first+last name (no Faker titles/suffixes), DOB, address, next of kin.
                    $login = $branch->is_default ? (($logins[$title] ?? null) ? \App\Models\User::query()->where('email', $logins[$title])->first() : null) : null;
                    $name = $login?->name ?? fake()->firstName().' '.fake()->lastName();
                    $employee = Employee::query()->create([
                        'code' => Employee::nextCode(),
                        'branch_id' => $branch->id, 'department_id' => $dept->id, 'designation_id' => $desig->id,
                        'manager_id' => $managerId,
                        'user_id' => $login?->id,
                        'name' => $name,
                        'email' => $login?->email ?? fake()->unique()->safeEmail(),
                        'phone' => fake()->numerify('04## ### ###'),
                        'date_of_birth' => CarbonImmutable::now()->subYears(fake()->numberBetween(20, 58))->subDays(fake()->numberBetween(0, 364))->toDateString(),
                        'gender' => fake()->randomElement(['male', 'female']),
                        'marital_status' => fake()->randomElement(['single', 'single', 'married']),
                        'present_address' => fake()->numberBetween(1, 220).' '.fake()->randomElement($streets).', '.$branch->city.' VIC '.($branch->postal_code ?: '3065'),
                        'emergency_contact' => fake()->firstName().' '.fake()->lastName().' · '.fake()->numerify('04## ### ###'),
                        'employment_type' => $title === 'General manager' ? 'full_time' : $types[$n % count($types)],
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

    /** A day shift per branch, assigned to everyone, with a month of clocked attendance. */
    private static function shiftsAndAttendance(): void
    {
        $engine = app(AttendanceEngine::class);

        foreach (Branch::query()->get() as $branch) {
            $shift = Shift::query()->create(['branch_id' => $branch->id, 'name' => 'Day', 'start_time' => '09:00', 'end_time' => '17:00', 'break_minutes' => 60, 'is_active' => true]);
            // Clock times must be built in the branch's timezone, then stored as UTC, so they fall
            // inside the branch's business day (otherwise the "out" lands past midnight and is missed).
            $tz = $branch->timezone ?: config('app.timezone');

            foreach (Employee::query()->where('branch_id', $branch->id)->get() as $employee) {
                ShiftAssignment::query()->create(['employee_id' => $employee->id, 'shift_id' => $shift->id, 'weekdays' => [1, 2, 3, 4, 5], 'effective_from' => CarbonImmutable::now($tz)->subMonths(2)->toDateString()]);

                for ($d = 1; $d <= 30; $d++) {
                    $day = CarbonImmutable::now($tz)->subDays($d)->startOfDay();
                    if ($day->isWeekend() || fake()->boolean(8)) {
                        continue; // weekends off; ~8% absent
                    }
                    $in = $day->setTime(9, fake()->randomElement([0, 0, 0, 7, 20]));      // mostly on time, sometimes late
                    $out = $day->setTime(17, fake()->randomElement([0, 0, 15, 45]));       // sometimes a little overtime
                    foreach (['in' => $in, 'out' => $out] as $type => $at) {
                        ClockEvent::query()->create(['employee_id' => $employee->id, 'branch_id' => $branch->id, 'type' => $type, 'source' => 'pos_pin', 'happened_at' => $at->utc()]);
                    }
                    $engine->recompute($employee, $day->toDateString());
                }
            }
        }
    }
}
