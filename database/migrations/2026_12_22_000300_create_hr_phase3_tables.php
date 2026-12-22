<?php

declare(strict_types=1);

use App\Support\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** HRMS Phase 3: leave types, policies, approval rules, requests, balances and balance transactions. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_leave_types', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            $table->string('code', 24);
            $table->string('name', 96);
            $table->string('unit', 10)->default('day'); // day | half_day | hour
            $table->boolean('is_paid')->default(true);
            $table->boolean('deducts_balance')->default(true);
            $table->boolean('affects_attendance')->default(true);
            $table->boolean('requires_approval')->default(true);
            $table->boolean('requires_attachment')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            TenantSchema::referencable($table);
        });

        Schema::create('hr_leave_policies', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'leave_type_id', 'hr_leave_types');
            TenantSchema::belongsTo($table, 'branch_id', 'branches', nullable: true);
            $table->string('employment_type', 16)->nullable(); // null = any
            $table->decimal('max_balance_days', 6, 2)->nullable();
            $table->string('accrual', 12)->default('yearly'); // none | monthly | yearly | per_hours
            $table->decimal('days_per_period', 6, 2)->default(0);
            $table->string('accrual_start', 12)->default('year_start'); // hire_date | year_start
            $table->boolean('prorate_on_hire')->default(true);
            $table->boolean('carryover_enabled')->default(false);
            $table->decimal('carryover_max_days', 6, 2)->nullable();
            $table->unsignedSmallInteger('carryover_expiry_months')->nullable();
            $table->boolean('allow_negative_balance')->default(false);
            $table->unsignedSmallInteger('priority')->default(0);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_leave_approval_rules', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'leave_type_id', 'hr_leave_types');
            TenantSchema::belongsTo($table, 'branch_id', 'branches', nullable: true);
            $table->decimal('auto_approve_up_to_days', 6, 2)->nullable(); // null = never auto-approve
            $table->boolean('requires_attachment')->default(false);
            $table->json('approver_chain')->nullable(); // ['manager','hr']
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_leave_requests', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'employee_id', 'hr_employees', cascade: true);
            TenantSchema::belongsTo($table, 'leave_type_id', 'hr_leave_types');
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('start_half')->default(false);
            $table->boolean('end_half')->default(false);
            $table->decimal('hours', 6, 2)->nullable();
            $table->decimal('effective_days', 6, 2)->default(0);
            $table->string('reason', 500)->nullable();
            $table->string('attachment_path', 255)->nullable();
            $table->string('status', 12)->default('draft'); // draft|submitted|approved|rejected|cancelled
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'employee_id', 'status']);
        });

        Schema::create('hr_leave_balances', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'employee_id', 'hr_employees', cascade: true);
            TenantSchema::belongsTo($table, 'leave_type_id', 'hr_leave_types');
            $table->unsignedSmallInteger('year');
            $table->decimal('balance_days', 8, 2)->default(0); // cached sum of transactions
            $table->timestamps();
            $table->unique(['tenant_id', 'employee_id', 'leave_type_id', 'year'], 'hr_leave_balances_unique');
            TenantSchema::referencable($table);
        });

        // Balances are never edited directly: every change is one of these signed transactions.
        Schema::create('hr_balance_transactions', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'leave_balance_id', 'hr_leave_balances', cascade: true);
            $table->string('type', 12); // accrual|taken|adjustment|carryover|expiry
            $table->decimal('days', 8, 2); // signed: + adds, - removes
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['tenant_id', 'leave_balance_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_balance_transactions');
        Schema::dropIfExists('hr_leave_balances');
        Schema::dropIfExists('hr_leave_requests');
        Schema::dropIfExists('hr_leave_approval_rules');
        Schema::dropIfExists('hr_leave_policies');
        Schema::dropIfExists('hr_leave_types');
    }
};
