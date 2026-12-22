<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One employee's pay for a run: earnings, deductions, tax, social security, employer cost and net. */
class Payslip extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_payslips';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'gross_minor' => 'integer', 'taxable_minor' => 'integer', 'tax_minor' => 'integer', 'deductions_minor' => 'integer',
            'ss_employee_minor' => 'integer', 'ss_employer_minor' => 'integer', 'employer_cost_minor' => 'integer', 'net_minor' => 'integer',
        ];
    }

    /** @return BelongsTo<PayrollRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return HasMany<PayslipLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class);
    }
}
