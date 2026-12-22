<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\Hr\Attendance;
use App\Models\Hr\Employee;
use App\Models\Hr\LeaveRequest;
use App\Models\Hr\LeaveType;
use App\Models\Hr\PayComponent;
use App\Models\Hr\PaymentBatch;
use App\Models\Hr\PayrollPeriod;
use App\Models\Hr\PayrollRun;
use App\Models\Hr\Payslip;
use App\Models\Hr\SalaryProfile;
use App\Models\Hr\SalaryStructure;
use App\Models\Hr\SocialSecurityPolicy;
use App\Models\Hr\TaxPolicy;
use App\Support\Hr\PayrollEngine;
use App\Support\Hr\PayrollService;
use Illuminate\Validation\ValidationException;

/*
 * HRMS Phase 4: a full payroll run with exact expected numbers (base + overtime + unpaid leave, tax
 * brackets, social security, employer cost) and the run/payslip state machine incl. forbidden moves.
 */

/**
 * $4,400 monthly employee (so hourly = 440000/176 = 2500, daily = 440000/22 = 20000):
 *  base 440000 + allowance 50000 + overtime 10h×2500×1.5 = 37500, less 2 unpaid-leave days (40000).
 *  gross 487500; tax 20% over 300000 = 37500; SS 5%/10% of gross = 24375 / 48750; a 10000 net deduction.
 */
function p4(): array
{
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    $branch->forceFill(['timezone' => 'UTC'])->save();
    $employee = Employee::query()->create(['code' => Employee::nextCode(), 'branch_id' => $branch->id, 'name' => 'Ada']);

    $allowance = PayComponent::query()->create(['code' => 'ALLOW', 'name' => 'Allowance', 'type' => 'earning', 'tax_effect' => 'taxable', 'calculation' => 'fixed', 'amount_minor' => 50000]);
    $deduction = PayComponent::query()->create(['code' => 'UNION', 'name' => 'Union dues', 'type' => 'deduction', 'tax_effect' => 'not_applicable', 'calculation' => 'fixed', 'amount_minor' => 10000]);
    $overtime = PayComponent::query()->create(['code' => 'OT', 'name' => 'Overtime', 'type' => 'earning', 'tax_effect' => 'taxable', 'calculation' => 'overtime', 'rate' => 1.5]);
    $structure = SalaryStructure::query()->create(['name' => 'Standard', 'is_active' => true, 'components' => [
        ['component_id' => $allowance->id], ['component_id' => $deduction->id], ['component_id' => $overtime->id],
    ]]);
    SalaryProfile::query()->create(['employee_id' => $employee->id, 'salary_structure_id' => $structure->id, 'base_salary_minor' => 440000, 'pay_type' => 'monthly', 'effective_from' => '2026-01-01']);

    Attendance::query()->create(['employee_id' => $employee->id, 'branch_id' => $branch->id, 'work_date' => '2026-03-10', 'status' => 'present', 'overtime_minutes' => 600]);

    $unpaid = LeaveType::query()->create(['code' => 'UNPAID', 'name' => 'Unpaid', 'unit' => 'day', 'is_paid' => false, 'deducts_balance' => false]);
    LeaveRequest::query()->create(['employee_id' => $employee->id, 'leave_type_id' => $unpaid->id, 'start_date' => '2026-03-16', 'end_date' => '2026-03-17', 'effective_days' => 2, 'status' => 'approved']);

    TaxPolicy::query()->create(['name' => 'PAYE', 'mode' => 'monthly', 'is_active' => true, 'brackets' => [
        ['from_minor' => 0, 'to_minor' => 300000, 'rate' => 0], ['from_minor' => 300000, 'to_minor' => null, 'rate' => 20],
    ]]);
    SocialSecurityPolicy::query()->create(['name' => 'Social', 'employee_rate' => 5, 'employer_rate' => 10, 'base_source' => 'gross', 'is_active' => true]);

    $period = PayrollPeriod::query()->create(['branch_id' => $branch->id, 'name' => 'March 2026', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31']);
    $run = PayrollRun::query()->create(['payroll_period_id' => $period->id, 'branch_id' => $branch->id, 'status' => 'draft']);

    return [$branch, $employee, $run];
}

it('calculates a payslip with exact expected numbers', function (): void {
    [, $employee, $run] = p4();
    $payslip = app(PayrollEngine::class)->calculate($run, $employee);

    expect($payslip->gross_minor)->toBe(487500)
        ->and($payslip->taxable_minor)->toBe(487500)
        ->and($payslip->tax_minor)->toBe(37500)
        ->and($payslip->ss_employee_minor)->toBe(24375)
        ->and($payslip->ss_employer_minor)->toBe(48750)
        ->and($payslip->deductions_minor)->toBe(10000)
        ->and($payslip->net_minor)->toBe(415625)
        ->and($payslip->employer_cost_minor)->toBe(536250)
        ->and($payslip->status)->toBe('calculated');
})->group('browser');

it('runs the run through its state machine to paid', function (): void {
    [, , $run] = p4();

    app(PayrollService::class)->generate($run);
    expect($run->fresh()->status)->toBe('calculated')
        ->and(Payslip::query()->where('payroll_run_id', $run->id)->count())->toBe(1);

    app(PayrollService::class)->approve($run->fresh());
    expect($run->fresh()->status)->toBe('approved')
        ->and(Payslip::query()->where('payroll_run_id', $run->id)->value('status'))->toBe('approved');

    app(PayrollService::class)->lock($run->fresh());
    $batch = app(PayrollService::class)->pay($run->fresh(), 'bank', 'RUN-1');

    expect($run->fresh()->status)->toBe('paid')
        ->and(Payslip::query()->where('payroll_run_id', $run->id)->value('status'))->toBe('paid')
        ->and($batch->kind)->toBe('wages')->and($batch->total_minor)->toBe(415625)
        // tax + SS (employee + employer) are remitted as a liability batch.
        ->and(PaymentBatch::query()->where('kind', 'remittance')->value('total_minor'))->toBe(37500 + 24375 + 48750);
})->group('browser');

it('forbids paying before lock and recalculating after approval', function (): void {
    [, , $run] = p4();
    app(PayrollService::class)->generate($run);

    // Cannot pay a run that is not locked.
    expect(fn () => app(PayrollService::class)->pay($run->fresh()))->toThrow(ValidationException::class);

    app(PayrollService::class)->approve($run->fresh());
    // Cannot regenerate once approved.
    expect(fn () => app(PayrollService::class)->generate($run->fresh()))->toThrow(ValidationException::class);
    // Cannot cancel a locked run.
    app(PayrollService::class)->lock($run->fresh());
    expect(fn () => app(PayrollService::class)->cancel($run->fresh()))->toThrow(ValidationException::class);
})->group('browser');

it('gates payroll setup and running by permission', function (): void {
    [, , $run] = p4();
    $tenant = tenant();
    inPanel($tenant);
    expect(App\Filament\Restaurant\Resources\Hr\PayComponentResource::canViewAny())->toBeTrue(); // owner

    $manager = hrStaff($tenant, 'manager');
    inPanel($tenant, $manager);
    expect(App\Filament\Restaurant\Resources\Hr\PayComponentResource::canViewAny())->toBeFalse(); // no payroll.manage_setup

    $accountant = hrStaff($tenant, 'accountant');
    inPanel($tenant, $accountant);
    expect(App\Filament\Restaurant\Resources\Hr\PayComponentResource::canViewAny())->toBeTrue()
        ->and($accountant->can('hrms.payroll.pay'))->toBeTrue();
})->group('browser');
