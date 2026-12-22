<?php

declare(strict_types=1);

namespace App\Support\Hr;

use App\Models\Hr\Attendance;
use App\Models\Hr\Employee;
use App\Models\Hr\LeaveRequest;
use App\Models\Hr\LeaveType;
use App\Models\Hr\PayComponent;
use App\Models\Hr\Payslip;
use App\Models\Hr\PayslipLine;
use App\Models\Hr\PayrollRun;
use App\Models\Hr\SalaryProfile;
use App\Models\Hr\SocialSecurityPolicy;
use App\Models\Hr\TaxPolicy;
use Illuminate\Support\Facades\DB;

/**
 * Builds one payslip for an employee in a run from their salary profile, the period's attendance
 * (worked hours, overtime) and unpaid leave, then the configured tax brackets and social security.
 * Money is in integer minor units. NOTE: the numbers must be checked against local tax law.
 */
final class PayrollEngine
{
    public const HOURS_PER_DAY = 8;
    public const DAYS_PER_MONTH = 22;

    public function calculate(PayrollRun $run, Employee $employee): Payslip
    {
        $run->loadMissing('period');
        $period = $run->period;
        $end = $period->end_date->toDateString();
        $profile = $this->profile($employee, $end);
        $monthHours = self::HOURS_PER_DAY * self::DAYS_PER_MONTH;

        $base = $profile !== null ? (int) $profile->base_salary_minor : 0;
        $hourly = $profile?->pay_type === 'hourly';
        $workedHours = (float) Attendance::query()->where('employee_id', $employee->id)
            ->whereBetween('work_date', [$period->start_date->toDateString(), $end])->sum('worked_minutes') / 60;
        $otHours = (float) Attendance::query()->where('employee_id', $employee->id)
            ->whereBetween('work_date', [$period->start_date->toDateString(), $end])->sum('overtime_minutes') / 60;

        $hourlyRate = $hourly ? $base : intdiv($base, $monthHours);
        $dailyRate = $hourly ? $base * self::HOURS_PER_DAY : intdiv($base, self::DAYS_PER_MONTH);
        $basePay = $hourly ? (int) round($base * $workedHours) : $base;

        /** @var list<array{label:string,kind:string,amount:int,taxable:bool,pre_tax:bool,reduces_gross:bool,component_id:?int}> $lines */
        $lines = [[
            'label' => __('Base pay'), 'kind' => 'earning', 'amount' => $basePay, 'taxable' => true, 'pre_tax' => false, 'reduces_gross' => false, 'component_id' => null,
        ]];

        foreach ((array) ($profile?->structure?->components ?? []) as $item) {
            $component = PayComponent::query()->where('is_active', true)->find($item['component_id'] ?? 0);
            if ($component === null) {
                continue;
            }
            $amount = (int) match ($component->calculation) {
                'percent_of_base' => round($basePay * (float) ($item['rate'] ?? $component->rate) / 100),
                'per_hour' => round((int) ($item['amount_minor'] ?? $component->amount_minor) * $workedHours),
                'overtime' => round($otHours * $hourlyRate * (float) ($item['rate'] ?? $component->rate)),
                'from_tips' => app(Gratuities::class)->shareFor($employee, $period->start_date->toDateString(), $end),
                default => (int) ($item['amount_minor'] ?? $component->amount_minor),
            };
            if ($amount === 0) {
                continue;
            }
            $lines[] = [
                'label' => $component->name,
                'kind' => $component->type === 'employer' ? 'employer' : ($component->type === 'deduction' ? 'deduction' : 'earning'),
                'amount' => $amount,
                'taxable' => $component->tax_effect === 'taxable',
                'pre_tax' => $component->tax_effect === 'pre_tax',
                'reduces_gross' => false,
                'component_id' => $component->id,
            ];
        }

        $unpaid = $this->unpaidLeaveDays($employee, $period->start_date->toDateString(), $end);
        if ($unpaid > 0) {
            $lines[] = ['label' => __('Unpaid leave'), 'kind' => 'deduction', 'amount' => (int) round($unpaid * $dailyRate), 'taxable' => false, 'pre_tax' => false, 'reduces_gross' => true, 'component_id' => null];
        }

        $sum = fn (callable $where): int => array_sum(array_map(fn ($l) => $where($l) ? $l['amount'] : 0, $lines));
        $grossEarnings = $sum(fn ($l) => $l['kind'] === 'earning');
        $reduceGross = $sum(fn ($l) => $l['reduces_gross']);
        $gross = $grossEarnings - $reduceGross;
        $taxable = $sum(fn ($l) => $l['kind'] === 'earning' && $l['taxable']) - $reduceGross - $sum(fn ($l) => $l['kind'] === 'deduction' && $l['pre_tax'] && ! $l['reduces_gross']);

        $tax = $this->tax($run->branch_id, max(0, $taxable), $end);
        [$ssEmployee, $ssEmployer] = $this->socialSecurity($run->branch_id, $gross, $base, $end);
        $netDeductions = $sum(fn ($l) => $l['kind'] === 'deduction' && ! $l['reduces_gross']);
        $employerComponents = $sum(fn ($l) => $l['kind'] === 'employer');

        $net = $gross - $tax - $ssEmployee - $netDeductions;
        $employerCost = $gross + $ssEmployer + $employerComponents;

        return DB::transaction(function () use ($run, $employee, $lines, $gross, $taxable, $tax, $netDeductions, $ssEmployee, $ssEmployer, $employerComponents, $employerCost, $net): Payslip {
            $payslip = Payslip::query()->updateOrCreate(
                ['payroll_run_id' => $run->id, 'employee_id' => $employee->id],
                [
                    'status' => 'calculated', 'gross_minor' => $gross, 'taxable_minor' => $taxable, 'tax_minor' => $tax,
                    'deductions_minor' => $netDeductions, 'ss_employee_minor' => $ssEmployee, 'ss_employer_minor' => $ssEmployer,
                    'employer_cost_minor' => $employerCost, 'net_minor' => $net,
                ],
            );
            $payslip->lines()->delete();
            foreach ($lines as $line) {
                $payslip->lines()->create(['pay_component_id' => $line['component_id'], 'label' => $line['label'], 'kind' => $line['kind'], 'amount_minor' => $line['amount']]);
            }
            if ($tax > 0) {
                $payslip->lines()->create(['label' => __('Income tax'), 'kind' => 'deduction', 'amount_minor' => $tax]);
            }
            if ($ssEmployee > 0) {
                $payslip->lines()->create(['label' => __('Social security (employee)'), 'kind' => 'deduction', 'amount_minor' => $ssEmployee]);
            }
            if ($ssEmployer > 0) {
                $payslip->lines()->create(['label' => __('Social security (employer)'), 'kind' => 'employer', 'amount_minor' => $ssEmployer]);
            }

            return $payslip;
        });
    }

    private function profile(Employee $employee, string $date): ?SalaryProfile
    {
        return SalaryProfile::query()->where('employee_id', $employee->id)
            ->where('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date))
            ->with('structure')->orderByDesc('effective_from')->first();
    }

    private function unpaidLeaveDays(Employee $employee, string $from, string $to): float
    {
        $unpaidTypes = LeaveType::query()->where('is_paid', false)->pluck('id');

        return (float) LeaveRequest::query()->where('employee_id', $employee->id)->where('status', 'approved')
            ->whereIn('leave_type_id', $unpaidTypes)
            ->where('start_date', '<=', $to)->where('end_date', '>=', $from)->sum('effective_days');
    }

    private function tax(?int $branchId, int $taxable, string $date): int
    {
        $policy = TaxPolicy::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', $date))
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date))
            ->orderByRaw('branch_id is null')->first();
        if ($policy === null) {
            return 0;
        }

        $tax = 0.0;
        foreach ((array) $policy->brackets as $bracket) {
            $fromB = (int) ($bracket['from_minor'] ?? 0);
            $toB = isset($bracket['to_minor']) && $bracket['to_minor'] !== null ? (int) $bracket['to_minor'] : null;
            if ($taxable <= $fromB) {
                continue;
            }
            $slice = ($toB === null ? $taxable : min($taxable, $toB)) - $fromB;
            $tax += $slice * (float) ($bracket['rate'] ?? 0) / 100;
        }
        $round = max(1, (int) $policy->rounding_minor);

        return (int) (round($tax / $round) * $round);
    }

    /** @return array{0:int,1:int} [employee, employer] */
    private function socialSecurity(?int $branchId, int $gross, int $base, string $date): array
    {
        $policy = SocialSecurityPolicy::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', $date))
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date))
            ->orderByRaw('branch_id is null')->first();
        if ($policy === null) {
            return [0, 0];
        }

        $baseAmount = $policy->base_source === 'base' ? $base : $gross;
        if ($policy->cap_minor !== null) {
            $baseAmount = min($baseAmount, (int) $policy->cap_minor);
        }

        return [
            (int) round($baseAmount * (float) $policy->employee_rate / 100),
            (int) round($baseAmount * (float) $policy->employer_rate / 100),
        ];
    }
}
