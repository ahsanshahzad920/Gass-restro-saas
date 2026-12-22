<?php

declare(strict_types=1);

use App\Support\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** HRMS Phase 2: shifts, shift assignments, geofences, raw clock events, computed attendance and policies. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_shifts', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('name', 96);
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->boolean('is_overnight')->default(false); // end <= start, computed on save
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            TenantSchema::referencable($table);
        });

        Schema::create('hr_shift_assignments', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'employee_id', 'hr_employees', cascade: true);
            TenantSchema::belongsTo($table, 'shift_id', 'hr_shifts');
            $table->json('weekdays'); // ISO weekdays 1..7 this assignment covers
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'employee_id', 'effective_from']);
        });

        Schema::create('hr_geofences', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('name', 96);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius_meters')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Every raw punch is kept; attendance is derived from these, never the other way round.
        Schema::create('hr_clock_events', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'employee_id', 'hr_employees', cascade: true);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('type', 4); // in | out
            $table->string('source', 10); // pos_pin | web | mobile
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('within_geofence')->nullable();
            $table->dateTime('happened_at');
            $table->timestamps();
            $table->index(['tenant_id', 'employee_id', 'happened_at']);
        });

        Schema::create('hr_attendance_policies', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            $table->string('name', 96);
            $table->string('scope', 12)->default('global'); // global | branch | department | employee
            TenantSchema::belongsTo($table, 'branch_id', 'branches', nullable: true);
            TenantSchema::belongsTo($table, 'department_id', 'hr_departments', nullable: true);
            TenantSchema::belongsTo($table, 'employee_id', 'hr_employees', nullable: true);
            $table->unsignedSmallInteger('priority')->default(0); // higher wins
            $table->string('rounding_type', 8)->default('none'); // none | nearest | up | down
            $table->unsignedSmallInteger('rounding_minutes')->default(5);
            $table->unsignedSmallInteger('grace_minutes')->default(5);
            $table->unsignedSmallInteger('mandatory_break_after_minutes')->nullable();
            $table->unsignedSmallInteger('mandatory_break_minutes')->default(0);
            $table->boolean('overtime_enabled')->default(true);
            $table->boolean('overtime_requires_approval')->default(true);
            $table->unsignedSmallInteger('overtime_rounding_minutes')->default(15);
            $table->unsignedSmallInteger('daily_overtime_after_minutes')->default(480);
            $table->decimal('multiplier_normal', 4, 2)->default(1);
            $table->decimal('multiplier_holiday', 4, 2)->default(2);
            $table->boolean('is_active')->default(true);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->timestamps();
        });

        Schema::create('hr_attendance', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'employee_id', 'hr_employees', cascade: true);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            TenantSchema::belongsTo($table, 'shift_id', 'hr_shifts', nullable: true);
            $table->date('work_date');
            $table->string('status', 12)->default('absent'); // present|late|absent|on_leave|holiday|half_day
            $table->unsignedSmallInteger('worked_minutes')->default(0);
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('early_leave_minutes')->default(0);
            $table->unsignedSmallInteger('overtime_minutes')->default(0);
            $table->dateTime('first_in')->nullable();
            $table->dateTime('last_out')->nullable();
            $table->string('correction_reason', 255)->nullable();
            $table->boolean('is_corrected')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'employee_id', 'work_date']);
            TenantSchema::referencable($table);
        });

        Schema::create('hr_overtime_requests', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'employee_id', 'hr_employees', cascade: true);
            TenantSchema::belongsTo($table, 'attendance_id', 'hr_attendance', nullable: true);
            $table->date('work_date');
            $table->unsignedSmallInteger('requested_minutes');
            $table->unsignedSmallInteger('approved_minutes')->nullable();
            $table->string('status', 12)->default('requested'); // requested | approved | rejected
            $table->string('reason', 255)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_overtime_requests');
        Schema::dropIfExists('hr_attendance');
        Schema::dropIfExists('hr_attendance_policies');
        Schema::dropIfExists('hr_clock_events');
        Schema::dropIfExists('hr_geofences');
        Schema::dropIfExists('hr_shift_assignments');
        Schema::dropIfExists('hr_shifts');
    }
};
