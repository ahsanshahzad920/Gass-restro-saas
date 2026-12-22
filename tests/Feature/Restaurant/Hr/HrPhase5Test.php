<?php

declare(strict_types=1);

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Filament\Restaurant\Pages\Hr\HrDashboard;
use App\Filament\Restaurant\Pages\Hr\SelfService;
use App\Models\Branch;
use App\Models\Hr\Attendance;
use App\Models\Hr\ClockEvent;
use App\Models\Hr\Employee;
use App\Models\Hr\GratuityBatch;
use App\Models\Hr\GratuityPolicy;
use App\Models\Hr\PayComponent;
use App\Models\Hr\PayrollPeriod;
use App\Models\Hr\PayrollRun;
use App\Models\Hr\SalaryProfile;
use App\Models\Hr\SalaryStructure;
use App\Models\Order;
use App\Support\Hr\Gratuities;
use App\Support\Hr\PayrollEngine;
use Illuminate\Validation\ValidationException;

/*
 * HRMS Phase 5: gratuity collection + split, feeding payroll's "from tips" component, the gratuity
 * state machine, the permission-aware dashboard and employee self-service (including clock-in).
 */

function p5(): array
{
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    $branch->forceFill(['timezone' => 'UTC'])->save();
    $a = Employee::query()->create(['code' => Employee::nextCode(), 'branch_id' => $branch->id, 'name' => 'Ada']);
    $b = Employee::query()->create(['code' => Employee::nextCode(), 'branch_id' => $branch->id, 'name' => 'Ben']);
    // 100h and 50h worked in the period.
    Attendance::query()->create(['employee_id' => $a->id, 'branch_id' => $branch->id, 'work_date' => '2026-03-10', 'status' => 'present', 'worked_minutes' => 6000]);
    Attendance::query()->create(['employee_id' => $b->id, 'branch_id' => $branch->id, 'work_date' => '2026-03-10', 'status' => 'present', 'worked_minutes' => 3000]);
    // $300 of POS tips in the period.
    for ($i = 0; $i < 3; $i++) {
        Order::factory()->create(['branch_id' => $branch->id, 'channel' => OrderChannel::Pos, 'type' => OrderType::Pickup, 'status' => OrderStatus::Completed, 'payment_status' => PaymentStatus::Paid, 'business_date' => '2026-03-12', 'subtotal_minor' => 0, 'total_minor' => 10000, 'tip_minor' => 10000]);
    }
    $policy = GratuityPolicy::query()->create(['name' => 'Pool', 'branch_id' => $branch->id, 'split_by' => 'hours', 'is_active' => true]);
    $batch = GratuityBatch::query()->create(['branch_id' => $branch->id, 'gratuity_policy_id' => $policy->id, 'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'status' => 'collected']);

    return [$branch, $a, $b, $batch];
}

it('collects POS tips and splits them by hours worked', function (): void {
    [, $a, $b, $batch] = p5();

    expect(app(Gratuities::class)->collect($batch))->toBe(30000);
    $shares = app(Gratuities::class)->preview($batch->fresh());

    expect($shares->firstWhere('employee_id', $a->id)->amount_minor)->toBe(20000) // 100/150
        ->and($shares->firstWhere('employee_id', $b->id)->amount_minor)->toBe(10000) // 50/150
        ->and((int) $batch->fresh()->shares()->sum('amount_minor'))->toBe(30000);
})->group('browser');

it('feeds an approved tip share into payroll as a from-tips earning', function (): void {
    [$branch, $a, , $batch] = p5();
    app(Gratuities::class)->collect($batch);
    app(Gratuities::class)->approve($batch->fresh());

    expect(app(Gratuities::class)->shareFor($a, '2026-03-01', '2026-03-31'))->toBe(20000);

    $tips = PayComponent::query()->create(['code' => 'TIPS', 'name' => 'Tips', 'type' => 'earning', 'tax_effect' => 'taxable', 'calculation' => 'from_tips']);
    $structure = SalaryStructure::query()->create(['name' => 'S', 'components' => [['component_id' => $tips->id]]]);
    SalaryProfile::query()->create(['employee_id' => $a->id, 'salary_structure_id' => $structure->id, 'base_salary_minor' => 0, 'pay_type' => 'monthly', 'effective_from' => '2026-01-01']);
    $period = PayrollPeriod::query()->create(['branch_id' => $branch->id, 'name' => 'Mar', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31']);
    $run = PayrollRun::query()->create(['payroll_period_id' => $period->id, 'branch_id' => $branch->id, 'status' => 'draft']);

    $payslip = app(PayrollEngine::class)->calculate($run, $a);
    expect($payslip->gross_minor)->toBe(20000)
        ->and($payslip->lines->firstWhere('label', 'Tips')->amount_minor)->toBe(20000);
})->group('browser');

it('runs the gratuity batch through its state machine and forbids a bad move', function (): void {
    [, , , $batch] = p5();
    app(Gratuities::class)->collect($batch);

    app(Gratuities::class)->approve($batch->fresh()); // collected → previewed → approved
    expect($batch->fresh()->status)->toBe('approved');

    app(Gratuities::class)->markDistributed($batch->fresh());
    expect($batch->fresh()->status)->toBe('distributed');

    // Cannot distribute again from a distributed batch.
    expect(fn () => app(Gratuities::class)->markDistributed($batch->fresh()))->toThrow(ValidationException::class);
})->group('browser');

it('self-service lets a linked employee clock in and see only their own data', function (): void {
    [, $a] = p5();
    $tenant = tenant();
    $cashier = hrStaff($tenant, 'cashier');
    $a->forceFill(['user_id' => $cashier->id])->save();

    inPanel($tenant, $cashier);
    expect(SelfService::canAccess())->toBeTrue()
        ->and(HrDashboard::canAccess())->toBeFalse(); // cashier has no dashboard.view

    $page = Livewire\Livewire::test(SelfService::class);
    expect($page->instance()->employee()->id)->toBe($a->id);
    $page->call('clock')->assertNotified();
    expect(ClockEvent::query()->where('employee_id', $a->id)->where('source', 'web')->exists())->toBeTrue();
})->group('browser');

it('the HR dashboard shows only the widgets the viewer may see', function (): void {
    [, $a] = p5();
    $tenant = tenant();
    inPanel($tenant); // owner
    expect(HrDashboard::canAccess())->toBeTrue();
    $widgets = Livewire\Livewire::test(HrDashboard::class)->instance()->widgets();
    expect($widgets)->toHaveKey('Total employees')->toHaveKey('Payroll cost (latest run)');

    $manager = hrStaff($tenant, 'manager');
    inPanel($tenant, $manager);
    $managerWidgets = Livewire\Livewire::test(HrDashboard::class)->instance()->widgets();
    expect($managerWidgets)->toHaveKey('Leave to approve')->not->toHaveKey('Payroll cost (latest run)');
})->group('browser');
