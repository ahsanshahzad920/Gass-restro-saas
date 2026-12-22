<?php

declare(strict_types=1);

namespace App\Support\Hr;

use App\Models\Hr\Employee;
use App\Models\Hr\PaymentBatch;
use App\Models\Hr\Payslip;
use App\Models\Hr\PayrollRun;
use Illuminate\Validation\ValidationException;

/**
 * The one way payroll runs and payslips change state. A run goes draft → calculating → calculated →
 * approved → locked → paid; it can be recalculated only before approval, and cancelled before it locks.
 * Every move is written to the HR transition log.
 */
final class PayrollService
{
    private const RUN = [
        'draft' => ['calculating', 'cancelled'],
        'calculating' => ['calculated', 'draft'],
        'calculated' => ['calculating', 'approved', 'cancelled'],
        'approved' => ['locked', 'calculating'],
        'locked' => ['paid'],
        'paid' => [],
    ];

    private const PAYSLIP = [
        'draft' => ['calculated'],
        'calculated' => ['approved'],
        'approved' => ['paid'],
    ];

    public function __construct(private PayrollEngine $engine) {}

    /** Generate (or regenerate) a run's payslips, landing it in "calculated". */
    public function generate(PayrollRun $run): PayrollRun
    {
        if (in_array($run->status, ['approved', 'locked', 'paid'], true)) {
            throw ValidationException::withMessages(['status' => __('This run can no longer be recalculated.')]);
        }

        HrStateMachine::transition($run, 'status', 'calculating', self::RUN);
        foreach ($this->employees($run) as $employee) {
            $this->engine->calculate($run, $employee);
        }
        HrStateMachine::transition($run, 'status', 'calculated', self::RUN);

        return $run;
    }

    public function approve(PayrollRun $run): PayrollRun
    {
        HrStateMachine::transition($run, 'status', 'approved', self::RUN);
        foreach ($run->payslips()->where('status', 'calculated')->get() as $payslip) {
            HrStateMachine::transition($payslip, 'status', 'approved', self::PAYSLIP);
        }

        return $run;
    }

    public function lock(PayrollRun $run): PayrollRun
    {
        return HrStateMachine::transition($run, 'status', 'locked', self::RUN);
    }

    /** Settle a locked run: create a wages batch, mark payslips paid, and remit the liabilities. */
    public function pay(PayrollRun $run, string $method = 'bank', ?string $reference = null, ?string $paidOn = null): PaymentBatch
    {
        if ($run->status !== 'locked') {
            throw ValidationException::withMessages(['status' => __('Only a locked run can be paid.')]);
        }

        $paidAt = $paidOn !== null ? \Illuminate\Support\Carbon::parse($paidOn) : now();
        $payslips = $run->payslips()->where('status', 'approved')->get();
        $batch = PaymentBatch::query()->create([
            'kind' => 'wages', 'method' => $method, 'reference' => $reference,
            'total_minor' => (int) $payslips->sum('net_minor'), 'paid_at' => $paidAt,
        ]);
        foreach ($payslips as $payslip) {
            $payslip->forceFill(['payment_batch_id' => $batch->id])->save();
            HrStateMachine::transition($payslip, 'status', 'paid', self::PAYSLIP);
        }

        // Remit the collected tax + social security as a single liability batch.
        $liabilities = (int) ($payslips->sum('tax_minor') + $payslips->sum('ss_employee_minor') + $payslips->sum('ss_employer_minor'));
        if ($liabilities > 0) {
            PaymentBatch::query()->create(['kind' => 'remittance', 'method' => $method, 'reference' => $reference, 'total_minor' => $liabilities, 'paid_at' => $paidAt]);
        }

        HrStateMachine::transition($run, 'status', 'paid', self::RUN);

        return $batch;
    }

    public function cancel(PayrollRun $run, ?string $reason = null): PayrollRun
    {
        if (in_array($run->status, ['locked', 'paid'], true)) {
            throw ValidationException::withMessages(['status' => __('A locked or paid run cannot be cancelled.')]);
        }
        $run->forceFill(['cancelled_reason' => $reason])->save();

        return HrStateMachine::transition($run, 'status', 'cancelled', self::RUN + ['cancelled' => []]);
    }

    /** @return \Illuminate\Support\Collection<int, Employee> */
    private function employees(PayrollRun $run): \Illuminate\Support\Collection
    {
        return Employee::query()->where('is_active', true)->where('branch_id', $run->branch_id)
            ->when($run->department_id !== null, fn ($q) => $q->where('department_id', $run->department_id))
            ->whereHas('salaryProfiles')->get();
    }
}
