<?php

declare(strict_types=1);

use App\Filament\Restaurant\Resources\Hr\LeaveTypeResource;
use App\Models\Branch;
use App\Models\Hr\BalanceTransaction;
use App\Models\Hr\Employee;
use App\Models\Hr\Holiday;
use App\Models\Hr\LeaveApprovalRule;
use App\Models\Hr\LeaveBalance;
use App\Models\Hr\LeavePolicy;
use App\Models\Hr\LeaveRequest;
use App\Models\Hr\LeaveType;
use App\Models\Hr\Shift;
use App\Models\Hr\ShiftAssignment;
use App\Support\Hr\Balances;
use App\Support\Hr\LeaveAccrual;
use App\Support\Hr\LeaveCalculator;
use App\Support\Hr\LeaveService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/*
 * HRMS Phase 3: leave day-counting (holidays + non-working days), balances-as-transactions, submit/
 * approve/reject/cancel state machine, auto-approve rules, negative-balance guard, accrual, carryover/
 * expiry, attachments and permissions.
 */

/** UTC branch, an employee working Mon–Fri, a Wednesday holiday, and a paid "Annual" leave type. */
function p3(): array
{
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    $branch->forceFill(['timezone' => 'UTC'])->save();
    $employee = Employee::query()->create(['code' => Employee::nextCode(), 'branch_id' => $branch->id, 'name' => 'Ada', 'employment_type' => 'full_time']);
    $shift = Shift::query()->create(['branch_id' => $branch->id, 'name' => 'Day', 'start_time' => '09:00', 'end_time' => '17:00', 'break_minutes' => 60]);
    ShiftAssignment::query()->create(['employee_id' => $employee->id, 'shift_id' => $shift->id, 'weekdays' => [1, 2, 3, 4, 5], 'effective_from' => '2026-01-01']);
    Holiday::query()->create(['name' => 'Mid-week', 'date' => '2026-03-11', 'recurring_yearly' => false]); // Wednesday
    $type = LeaveType::query()->create(['code' => 'ANNUAL', 'name' => 'Annual', 'unit' => 'day', 'is_paid' => true, 'deducts_balance' => true, 'affects_attendance' => true, 'requires_approval' => true]);

    return [$branch, $employee, $type];
}

function annualLeave(Employee $e, LeaveType $t, string $from = '2026-03-09', string $to = '2026-03-13', bool $startHalf = false): LeaveRequest
{
    return LeaveRequest::query()->create([
        'employee_id' => $e->id, 'leave_type_id' => $t->id, 'start_date' => $from, 'end_date' => $to,
        'start_half' => $startHalf, 'status' => 'draft',
    ]);
}

it('counts leave days skipping holidays and non-working days, with half days', function (): void {
    [, $employee, $type] = p3();
    $calc = app(LeaveCalculator::class);

    // Mon–Fri minus the Wednesday holiday = 4 working days.
    expect($calc->effectiveDays($employee, $type, '2026-03-09', '2026-03-13'))->toBe(4.0)
        ->and($calc->effectiveDays($employee, $type, '2026-03-09', '2026-03-13', startHalf: true))->toBe(3.5)
        // A weekend (Sat–Sun) is zero working days.
        ->and($calc->effectiveDays($employee, $type, '2026-03-14', '2026-03-15'))->toBe(0.0);
})->group('browser');

it('approving deducts the balance as a transaction; the balance is their sum', function (): void {
    [, $employee, $type] = p3();
    app(Balances::class)->apply($employee, $type, 2026, 'accrual', 10);

    $request = annualLeave($employee, $type);
    app(LeaveService::class)->submit($request);        // 4 working days
    app(LeaveService::class)->approve($request->fresh());

    expect((float) $request->fresh()->effective_days)->toBe(4.0)
        ->and(app(Balances::class)->current($employee, $type, 2026))->toBe(6.0)
        ->and((float) BalanceTransaction::query()->sum('days'))->toBe(6.0)
        ->and($request->fresh()->status)->toBe('approved');
})->group('browser');

it('auto-approves within the rule threshold', function (): void {
    [$branch, $employee, $type] = p3();
    app(Balances::class)->apply($employee, $type, 2026, 'accrual', 10);
    LeaveApprovalRule::query()->create(['leave_type_id' => $type->id, 'auto_approve_up_to_days' => 5, 'is_active' => true]);

    $request = annualLeave($employee, $type);
    app(LeaveService::class)->submit($request);

    expect($request->fresh()->status)->toBe('approved');
})->group('browser');

it('blocks a negative balance unless the policy allows it', function (): void {
    [$branch, $employee, $type] = p3();
    app(Balances::class)->apply($employee, $type, 2026, 'accrual', 2); // only 2 days, request needs 4
    $policy = LeavePolicy::query()->create(['leave_type_id' => $type->id, 'accrual' => 'none', 'allow_negative_balance' => false, 'is_active' => true]);

    $request = annualLeave($employee, $type);
    app(LeaveService::class)->submit($request);
    expect(fn () => app(LeaveService::class)->approve($request->fresh()))->toThrow(ValidationException::class);

    $policy->forceFill(['allow_negative_balance' => true])->save();
    app(LeaveService::class)->approve($request->fresh());
    expect(app(Balances::class)->current($employee, $type, 2026))->toBe(-2.0);
})->group('browser');

it('cancelling an approved request gives the balance back', function (): void {
    [, $employee, $type] = p3();
    app(Balances::class)->apply($employee, $type, 2026, 'accrual', 10);
    $request = annualLeave($employee, $type);
    app(LeaveService::class)->submit($request);
    app(LeaveService::class)->approve($request->fresh());
    expect(app(Balances::class)->current($employee, $type, 2026))->toBe(6.0);

    app(LeaveService::class)->cancel($request->fresh());
    expect(app(Balances::class)->current($employee, $type, 2026))->toBe(10.0)
        ->and($request->fresh()->status)->toBe('cancelled');
})->group('browser');

it('accrues monthly, is idempotent, and caps at the maximum', function (): void {
    [, $employee, $type] = p3();
    LeavePolicy::query()->create(['leave_type_id' => $type->id, 'accrual' => 'monthly', 'days_per_period' => 1.5, 'max_balance_days' => 2, 'is_active' => true]);
    $march = CarbonImmutable::parse('2026-03-15');

    app(LeaveAccrual::class)->accrue($march);
    app(LeaveAccrual::class)->accrue($march); // same month again -> no double accrual
    expect(app(Balances::class)->current($employee, $type, 2026))->toBe(1.5);

    app(LeaveAccrual::class)->accrue(CarbonImmutable::parse('2026-04-15')); // would be 3.0 but capped at 2
    expect(app(Balances::class)->current($employee, $type, 2026))->toBe(2.0);
})->group('browser');

it('carries over capped days and expires the rest at year end', function (): void {
    [, $employee, $type] = p3();
    LeavePolicy::query()->create(['leave_type_id' => $type->id, 'accrual' => 'none', 'carryover_enabled' => true, 'carryover_max_days' => 5, 'is_active' => true]);
    app(Balances::class)->apply($employee, $type, 2026, 'accrual', 8);

    $moved = app(LeaveAccrual::class)->carryover(2026);

    expect($moved)->toBe(1)
        ->and(app(Balances::class)->current($employee, $type, 2026))->toBe(5.0)  // 8 - 3 expired
        ->and(app(Balances::class)->current($employee, $type, 2027))->toBe(5.0); // carried over (capped)
})->group('browser');

it('forbids an illegal state move and requires a mandatory attachment', function (): void {
    [, $employee, $type] = p3();

    // draft cannot jump straight to approved.
    $r = annualLeave($employee, $type);
    expect(fn () => app(LeaveService::class)->approve($r))->toThrow(ValidationException::class);

    // A type that needs an attachment cannot be submitted without one.
    $type->forceFill(['requires_attachment' => true])->save();
    $r2 = annualLeave($employee, $type);
    expect(fn () => app(LeaveService::class)->submit($r2))->toThrow(ValidationException::class);
})->group('browser');

it('gates leave setup by permission', function (): void {
    [, , $type] = p3();
    $tenant = tenant();
    inPanel($tenant);
    expect(LeaveTypeResource::canViewAny())->toBeTrue(); // owner

    $manager = hrStaff($tenant, 'manager');
    inPanel($tenant, $manager);
    expect(LeaveTypeResource::canViewAny())->toBeFalse() // manager lacks manage_types_policies
        ->and($manager->can('hrms.leave.approve'))->toBeTrue();
})->group('browser');
