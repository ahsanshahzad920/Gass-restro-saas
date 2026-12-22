<?php

declare(strict_types=1);

use App\Support\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** HRMS Phase 1: organisation (departments, designations, document types, holidays) and employees. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_departments', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('name', 96);
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            TenantSchema::referencable($table);
        });

        Schema::create('hr_designations', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            TenantSchema::belongsTo($table, 'department_id', 'hr_departments', nullable: true);
            $table->string('name', 96);
            $table->string('salary_grade', 48)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            TenantSchema::referencable($table);
        });

        Schema::create('hr_document_types', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            $table->string('name', 96);
            $table->boolean('requires_expiry')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            TenantSchema::referencable($table);
        });

        Schema::create('hr_holidays', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches', nullable: true); // null = all branches
            $table->string('name', 96);
            $table->date('date');
            $table->boolean('recurring_yearly')->default(false);
            $table->timestamps();
        });

        Schema::create('hr_employees', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            TenantSchema::belongsTo($table, 'department_id', 'hr_departments', nullable: true);
            TenantSchema::belongsTo($table, 'designation_id', 'hr_designations', nullable: true);
            $table->unsignedBigInteger('manager_id')->nullable(); // self-reference FK added after the table exists
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // optional platform login
            $table->string('code', 24);
            $table->string('name', 120);
            $table->string('email', 120)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('emergency_contact', 160)->nullable();
            $table->text('id_number')->nullable()->comment('encrypted');
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 16)->nullable();
            $table->string('marital_status', 16)->nullable();
            $table->string('employment_type', 16)->default('full_time');
            $table->date('hire_date')->nullable();
            $table->date('termination_date')->nullable();
            $table->string('termination_reason', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('present_address', 255)->nullable();
            $table->string('permanent_address', 255)->nullable();
            // Bank details: encrypted at rest, masked in the UI without hrms.employees.view_bank.
            $table->string('bank_name', 96)->nullable();
            $table->string('bank_branch', 96)->nullable();
            $table->string('account_name', 96)->nullable();
            $table->text('account_number')->nullable()->comment('encrypted');
            $table->text('swift')->nullable()->comment('encrypted');
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'code']);
            TenantSchema::referencable($table);
        });

        // Self-referencing manager within the same tenant, added now that (tenant_id, id) is indexed.
        Schema::table('hr_employees', function (Blueprint $table): void {
            $table->foreign(['tenant_id', 'manager_id'])->references(['tenant_id', 'id'])->on('hr_employees')->restrictOnDelete();
        });

        Schema::create('hr_employee_documents', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'employee_id', 'hr_employees', cascade: true);
            TenantSchema::belongsTo($table, 'document_type_id', 'hr_document_types', nullable: true);
            $table->string('name', 160);
            $table->string('file_path', 255)->nullable();
            $table->date('expiry_date')->nullable();
            $table->timestamps();
        });

        // One state-transition log for every HR state machine (leave, overtime, payroll, payslip, gratuity).
        Schema::create('hr_transitions', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            $table->string('subject_type', 64);
            $table->unsignedBigInteger('subject_id');
            $table->string('from_state', 32)->nullable();
            $table->string('to_state', 32);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['tenant_id', 'subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_transitions');
        Schema::dropIfExists('hr_employee_documents');
        Schema::dropIfExists('hr_employees');
        Schema::dropIfExists('hr_holidays');
        Schema::dropIfExists('hr_document_types');
        Schema::dropIfExists('hr_designations');
        Schema::dropIfExists('hr_departments');
    }
};
