<?php

declare(strict_types=1);

use App\Support\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A row only records an owner's choice. Switching a module off never touches its data.
        Schema::create('tenant_modules', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('module', 64);
            $table->boolean('is_enabled');
            $table->timestamps();

            $table->unique(['tenant_id', 'module']);
        });

        Schema::table('memberships', function (Blueprint $table) {
            $table->unsignedTinyInteger('pos_pin_attempts')->default(0)->after('pos_pin');
            $table->dateTime('pos_pin_locked_until')->nullable()->after('pos_pin_attempts');
            $table->unique(['tenant_id', 'pos_pin']);
            TenantSchema::referencable($table);
        });

        Schema::create('branch_membership', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'membership_id', 'memberships', cascade: true);
            TenantSchema::belongsTo($table, 'branch_id', 'branches', cascade: true);

            $table->unique(['membership_id', 'branch_id']);
        });

        Schema::create('tenant_settings', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            // RESTRICT: MySQL forbids a cascading key on a column a stored generated column reads.
            TenantSchema::belongsTo($table, 'branch_id', 'branches', nullable: true);
            $table->string('key', 96);
            $table->json('value');
            $table->timestamps();

            $table->unsignedBigInteger('branch_key')->storedAs('coalesce(branch_id, 0)');
            $table->unique(['tenant_id', 'branch_key', 'key']);
        });

        Schema::create('reasons', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('type', 24);
            $table->json('label');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
            $table->index(['tenant_id', 'type', 'is_active']);
        });

        Schema::create('order_counters', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->date('business_date');
            $table->unsignedInteger('last_number')->default(0);

            $table->unique(['tenant_id', 'branch_id', 'business_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_counters');
        Schema::dropIfExists('reasons');
        Schema::dropIfExists('tenant_settings');
        Schema::dropIfExists('branch_membership');
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropUnique('memberships_tenant_key');
            $table->dropUnique(['tenant_id', 'pos_pin']);
            $table->dropColumn(['pos_pin_attempts', 'pos_pin_locked_until']);
        });
        Schema::dropIfExists('tenant_modules');
    }
};
