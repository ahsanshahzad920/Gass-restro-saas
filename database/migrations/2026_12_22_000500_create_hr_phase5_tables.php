<?php

declare(strict_types=1);

use App\Support\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** HRMS Phase 5: gratuity (tips) policies, batches and shares, plus a per-user HR dashboard layout. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_gratuity_policies', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches', nullable: true);
            $table->string('name', 96);
            $table->string('pool_by', 10)->default('branch'); // branch | shift
            $table->string('split_by', 10)->default('hours'); // hours | points
            $table->json('excluded_roles')->nullable(); // role keys that get no share
            $table->json('points_by_designation')->nullable(); // {designation_id: points} for points split
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            TenantSchema::referencable($table);
        });

        Schema::create('hr_gratuity_batches', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            TenantSchema::belongsTo($table, 'gratuity_policy_id', 'hr_gratuity_policies', nullable: true);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 12)->default('collected'); // collected | previewed | approved | distributed
            $table->bigInteger('collected_minor')->default(0);
            $table->timestamps();
            TenantSchema::referencable($table);
        });

        Schema::create('hr_gratuity_shares', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'gratuity_batch_id', 'hr_gratuity_batches', cascade: true);
            TenantSchema::belongsTo($table, 'employee_id', 'hr_employees', cascade: true);
            $table->decimal('basis', 10, 2)->default(0); // hours worked or points
            $table->bigInteger('amount_minor')->default(0);
            $table->timestamps();
        });

        Schema::create('hr_dashboard_layouts', function (Blueprint $table): void {
            $table->id();
            TenantSchema::owned($table);
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->json('widgets'); // ordered list of visible widget keys
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_dashboard_layouts');
        Schema::dropIfExists('hr_gratuity_shares');
        Schema::dropIfExists('hr_gratuity_batches');
        Schema::dropIfExists('hr_gratuity_policies');
    }
};
