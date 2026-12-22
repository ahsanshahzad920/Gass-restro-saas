<?php

declare(strict_types=1);

use App\Support\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** HRMS Phase 4: payroll — components, structures, salary profiles, tax/SS policies, runs and payslips. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_pay_components', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            $table->string('code', 24);
            $table->string('name', 96);
            $table->string('type', 20); // earning | deduction | employer
            $table->string('tax_effect', 16)->default('taxable'); // taxable | pre_tax | not_applicable
            $table->boolean('affects_net')->default(true);
            $table->string('calculation', 20)->default('fixed'); // fixed | percent_of_base | per_hour | overtime | from_tips
            $table->bigInteger('amount_minor')->default(0);
            $table->decimal('rate', 8, 3)->default(0);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            TenantSchema::referencable($table);
        });

        Schema::create('hr_salary_structures', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            $table->string('name', 96);
            $table->json('components')->nullable(); // [{component_id, amount_minor?, rate?}]
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            TenantSchema::referencable($table);
        });

        Schema::create('hr_salary_profiles', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'employee_id', 'hr_employees', cascade: true);
            TenantSchema::belongsTo($table, 'salary_structure_id', 'hr_salary_structures', nullable: true);
            $table->bigInteger('base_salary_minor')->default(0);
            $table->string('pay_type', 10)->default('monthly'); // monthly | hourly
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'employee_id', 'effective_from']);
        });

        Schema::create('hr_tax_policies', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches', nullable: true);
            $table->string('name', 96);
            $table->string('mode', 10)->default('monthly'); // monthly | annual
            $table->json('brackets')->nullable(); // [{from_minor, to_minor|null, rate}]
            $table->unsignedInteger('rounding_minor')->default(0);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_social_security_policies', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches', nullable: true);
            $table->string('name', 96);
            $table->decimal('employee_rate', 6, 3)->default(0);
            $table->decimal('employer_rate', 6, 3)->default(0);
            $table->string('base_source', 8)->default('gross'); // gross | base
            $table->bigInteger('cap_minor')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_payroll_periods', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('name', 96);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 10)->default('open'); // open | closed
            $table->timestamps();
            TenantSchema::referencable($table);
        });

        Schema::create('hr_payment_batches', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            $table->string('kind', 12)->default('wages'); // wages | remittance
            $table->string('method', 24)->default('bank');
            $table->string('reference', 96)->nullable();
            $table->bigInteger('total_minor')->default(0);
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
            TenantSchema::referencable($table);
        });

        Schema::create('hr_payroll_runs', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'payroll_period_id', 'hr_payroll_periods');
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            TenantSchema::belongsTo($table, 'department_id', 'hr_departments', nullable: true);
            $table->string('status', 12)->default('draft'); // draft|calculating|calculated|approved|locked|paid
            $table->string('notes', 255)->nullable();
            $table->string('cancelled_reason', 255)->nullable();
            $table->timestamps();
            TenantSchema::referencable($table);
        });

        Schema::create('hr_payslips', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'payroll_run_id', 'hr_payroll_runs', cascade: true);
            TenantSchema::belongsTo($table, 'employee_id', 'hr_employees', cascade: true);
            TenantSchema::belongsTo($table, 'payment_batch_id', 'hr_payment_batches', nullable: true);
            $table->string('status', 10)->default('draft'); // draft | calculated | approved | paid
            $table->bigInteger('gross_minor')->default(0);
            $table->bigInteger('taxable_minor')->default(0);
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('deductions_minor')->default(0);
            $table->bigInteger('ss_employee_minor')->default(0);
            $table->bigInteger('ss_employer_minor')->default(0);
            $table->bigInteger('employer_cost_minor')->default(0);
            $table->bigInteger('net_minor')->default(0);
            $table->timestamps();
            TenantSchema::referencable($table);
        });

        Schema::create('hr_payslip_lines', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'payslip_id', 'hr_payslips', cascade: true);
            TenantSchema::belongsTo($table, 'pay_component_id', 'hr_pay_components', nullable: true);
            $table->string('label', 96);
            $table->string('kind', 10); // earning | deduction | employer
            $table->bigInteger('amount_minor')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_payslip_lines');
        Schema::dropIfExists('hr_payslips');
        Schema::dropIfExists('hr_payroll_runs');
        Schema::dropIfExists('hr_payment_batches');
        Schema::dropIfExists('hr_payroll_periods');
        Schema::dropIfExists('hr_social_security_policies');
        Schema::dropIfExists('hr_tax_policies');
        Schema::dropIfExists('hr_salary_profiles');
        Schema::dropIfExists('hr_salary_structures');
        Schema::dropIfExists('hr_pay_components');
    }
};
