<?php

declare(strict_types=1);

use App\Filament\Restaurant\Resources\Hr\AttendanceResource;
use App\Filament\Restaurant\Resources\Hr\ShiftResource;
use App\Models\Branch;
use App\Models\Hr\Attendance;
use App\Models\Hr\AttendancePolicy;
use App\Models\Hr\ClockEvent;
use App\Models\Hr\Employee;
use App\Models\Hr\Geofence;
use App\Models\Hr\Holiday;
use App\Models\Hr\OvertimeRequest;
use App\Models\Hr\Shift;
use App\Models\Hr\ShiftAssignment;
use App\Support\Hr\AttendanceEngine;
use App\Support\Hr\ClockService;
use App\Support\Hr\HrStateMachine;
use Illuminate\Validation\ValidationException;

/*
 * HRMS Phase 2: shifts, raw clock events and the attendance engine (late, overtime, overnight, holiday,
 * absent), geofence checks, the clock service, overtime approvals and permission/branch scoping.
 */

/** A UTC-timezone branch (so attendance maths is exact) + a day shift 09:00–17:00 assigned every weekday. */
function p2(): array
{
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    $branch->forceFill(['timezone' => 'UTC'])->save();
    $employee = Employee::query()->create(['code' => Employee::nextCode(), 'branch_id' => $branch->id, 'name' => 'Ada']);
    $shift = Shift::query()->create(['branch_id' => $branch->id, 'name' => 'Day', 'start_time' => '09:00', 'end_time' => '17:00', 'break_minutes' => 60]);
    ShiftAssignment::query()->create(['employee_id' => $employee->id, 'shift_id' => $shift->id, 'weekdays' => [1, 2, 3, 4, 5, 6, 7], 'effective_from' => '2026-01-01']);

    return [$branch, $employee, $shift];
}

function punch(Employee $e, Branch $b, string $type, string $at): void
{
    ClockEvent::query()->create(['employee_id' => $e->id, 'branch_id' => $b->id, 'type' => $type, 'source' => 'web', 'happened_at' => $at]);
}

it('computes paid shift minutes and the overnight flag', function (): void {
    [$branch] = p2();
    $day = Shift::query()->where('name', 'Day')->firstOrFail();
    $night = Shift::query()->create(['branch_id' => $branch->id, 'name' => 'Night', 'start_time' => '22:00', 'end_time' => '06:00', 'break_minutes' => 0]);

    expect($day->minutes())->toBe(420)->and($day->is_overnight)->toBeFalse()
        ->and($night->minutes())->toBe(480)->and($night->is_overnight)->toBeTrue();
})->group('browser');

it('computes a late, present day from the punches', function (): void {
    [$branch, $employee] = p2();
    punch($employee, $branch, 'in', '2026-03-10 09:20:00');  // Tuesday, 20 min late (grace 5)
    punch($employee, $branch, 'out', '2026-03-10 17:00:00');

    $a = app(AttendanceEngine::class)->recompute($employee, '2026-03-10');
    expect($a->status)->toBe('late')->and($a->late_minutes)->toBe(15)->and($a->worked_minutes)->toBe(460);
})->group('browser');

it('counts overtime past the daily threshold', function (): void {
    [$branch, $employee] = p2();
    AttendancePolicy::query()->create(['name' => 'OT', 'scope' => 'global', 'grace_minutes' => 5, 'overtime_enabled' => true, 'overtime_requires_approval' => false, 'overtime_rounding_minutes' => 15, 'daily_overtime_after_minutes' => 240, 'is_active' => true]);
    punch($employee, $branch, 'in', '2026-03-10 09:00:00');
    punch($employee, $branch, 'out', '2026-03-10 17:00:00'); // 480 worked, OT after 240 = 240

    $a = app(AttendanceEngine::class)->recompute($employee, '2026-03-10');
    expect($a->worked_minutes)->toBe(480)->and($a->overtime_minutes)->toBe(240)->and($a->status)->toBe('present');
})->group('browser');

it('handles an overnight shift crossing midnight', function (): void {
    [$branch, $employee] = p2();
    $night = Shift::query()->create(['branch_id' => $branch->id, 'name' => 'Night', 'start_time' => '22:00', 'end_time' => '06:00', 'break_minutes' => 0]);
    ShiftAssignment::query()->where('employee_id', $employee->id)->update(['shift_id' => $night->id]);
    punch($employee, $branch, 'in', '2026-03-10 22:00:00');
    punch($employee, $branch, 'out', '2026-03-11 06:00:00');

    $a = app(AttendanceEngine::class)->recompute($employee, '2026-03-10');
    expect($a->worked_minutes)->toBe(480)->and($a->status)->toBe('present')->and($a->late_minutes)->toBe(0);
})->group('browser');

it('computes a normal on-time day with the break deducted (7.5h, not late)', function (): void {
    [$branch, $employee] = p2();
    AttendancePolicy::query()->create(['name' => 'Break', 'scope' => 'global', 'grace_minutes' => 5, 'mandatory_break_after_minutes' => 360, 'mandatory_break_minutes' => 30, 'is_active' => true]);
    punch($employee, $branch, 'in', '2026-03-10 09:00:00');
    punch($employee, $branch, 'out', '2026-03-10 17:00:00'); // 8h gross − 30 min break = 7.5h

    $a = app(AttendanceEngine::class)->recompute($employee, '2026-03-10');
    expect($a->worked_minutes)->toBe(450)->and($a->status)->toBe('present')
        ->and($a->late_minutes)->toBe(0)->and($a->overtime_minutes)->toBe(0);
})->group('browser');

it('never writes an attendance row in the future for approved leave', function (): void {
    [$branch, $employee] = p2();
    $type = App\Models\Hr\LeaveType::query()->create(['code' => 'ANN', 'name' => 'Annual', 'unit' => 'day', 'is_paid' => true, 'deducts_balance' => false, 'requires_approval' => false, 'affects_attendance' => true]);
    // A request that starts in the past and runs well into the future.
    $request = App\Models\Hr\LeaveRequest::query()->create([
        'employee_id' => $employee->id, 'leave_type_id' => $type->id,
        'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDays(10)->toDateString(), 'status' => 'draft',
    ]);
    app(App\Support\Hr\LeaveService::class)->submit($request); // auto-approves + marks attendance

    $future = Attendance::query()->where('employee_id', $employee->id)->where('work_date', '>', now()->toDateString())->count();
    expect($future)->toBe(0);
})->group('browser');

it('marks a holiday and an absent day', function (): void {
    [$branch, $employee] = p2();
    Holiday::query()->create(['name' => 'Public holiday', 'date' => '2026-03-10', 'recurring_yearly' => false]);

    expect(app(AttendanceEngine::class)->recompute($employee, '2026-03-10')->status)->toBe('holiday')
        ->and(app(AttendanceEngine::class)->recompute($employee, '2026-03-11')->status)->toBe('absent'); // scheduled, no punches
})->group('browser');

it('checks a mobile punch against the branch geofence', function (): void {
    [$branch, $employee] = p2();
    Geofence::query()->create(['branch_id' => $branch->id, 'name' => 'Store', 'latitude' => -37.8100, 'longitude' => 144.9600, 'radius_meters' => 150, 'is_active' => true]);

    $inside = app(ClockService::class)->punch($employee, 'in', 'mobile', -37.8101, 144.9601);
    $outside = app(ClockService::class)->punch($employee, 'out', 'mobile', -37.8200, 144.9700);
    expect($inside->within_geofence)->toBeTrue()->and($outside->within_geofence)->toBeFalse();
})->group('browser');

it('the clock service punches and recomputes attendance', function (): void {
    [$branch, $employee] = p2();
    expect(app(ClockService::class)->toggle($employee, 'pos_pin'))->toBe('in')
        ->and(app(ClockService::class)->isClockedIn($employee))->toBeTrue()
        ->and(app(ClockService::class)->toggle($employee, 'pos_pin'))->toBe('out');

    expect(Attendance::query()->where('employee_id', $employee->id)->exists())->toBeTrue();
})->group('browser');

it('runs overtime through the state machine and forbids a bad move', function (): void {
    [, $employee] = p2();
    $req = OvertimeRequest::query()->create(['employee_id' => $employee->id, 'work_date' => '2026-03-10', 'requested_minutes' => 60, 'status' => 'requested']);

    HrStateMachine::transition($req, 'status', 'approved', ['requested' => ['approved', 'rejected']]);
    expect($req->fresh()->status)->toBe('approved')
        ->and(App\Models\Hr\Transition::query()->where('subject_id', $req->id)->where('to_state', 'approved')->exists())->toBeTrue();

    expect(fn () => HrStateMachine::transition($req->fresh(), 'status', 'approved', ['requested' => ['approved', 'rejected']]))
        ->toThrow(ValidationException::class);
})->group('browser');

it('lets a staff member clock in from the POS "Who is serving?" screen', function (): void {
    [$branch, $employee] = p2();
    $tenant = tenant();
    $cashier = hrStaff($tenant, 'cashier');
    $employee->forceFill(['user_id' => $cashier->id])->save();
    $register = App\Models\Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);
    // Clock-in from the POS is PIN-confirmed, so the staffer needs a PIN to punch.
    $membership = App\Models\Membership::query()->where('user_id', $cashier->id)->firstOrFail();
    app(App\Actions\Staff\PosPin::class)->set($membership, '2580');

    $c = Livewire\Livewire::test(App\Filament\Restaurant\Pages\Pos::class)->set('registerId', $register->id)->set('pinUserId', $cashier->id)->set('pin', '2580');
    expect($c->instance()->canClock())->toBeTrue();

    $c->call('clock')->assertNotified();
    expect(ClockEvent::query()->where('employee_id', $employee->id)->where('source', 'pos_pin')->exists())->toBeTrue();
})->group('browser');

it('gates shifts by permission and scopes attendance to a branch', function (): void {
    [$b1, $employee] = p2();
    $tenant = tenant();
    $b2 = new Branch;
    $b2->forceFill(['name' => 'North', 'slug' => 'north', 'timezone' => 'UTC', 'is_active' => true])->saveQuietly();
    $other = Employee::query()->create(['code' => Employee::nextCode(), 'branch_id' => $b2->id, 'name' => 'Ben']);
    Attendance::query()->create(['employee_id' => $employee->id, 'branch_id' => $b1->id, 'work_date' => '2026-03-10', 'status' => 'present']);
    $a2 = Attendance::query()->create(['employee_id' => $other->id, 'branch_id' => $b2->id, 'work_date' => '2026-03-10', 'status' => 'present']);

    $cashier = hrStaff($tenant, 'cashier');
    inPanel($tenant, $cashier);
    expect(ShiftResource::canCreate())->toBeFalse();

    $manager = hrStaff($tenant, 'manager', $b1->id);
    inPanel($tenant, $manager);
    expect(ShiftResource::canViewAny())->toBeTrue()
        ->and(AttendanceResource::getEloquentQuery()->pluck('id')->all())->not->toContain($a2->id);
})->group('browser');
