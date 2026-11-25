<?php

declare(strict_types=1);

use App\Support\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('name', 96);
            $table->string('type', 16);
            $table->unsignedInteger('radius_meters')->nullable();
            $table->json('polygon')->nullable()->comment('[[lat, lng], ...]');
            $table->decimal('min_latitude', 10, 7)->nullable()->comment('Bounding box, checked before the polygon');
            $table->decimal('max_latitude', 10, 7)->nullable();
            $table->decimal('min_longitude', 10, 7)->nullable();
            $table->decimal('max_longitude', 10, 7)->nullable();
            $table->unsignedBigInteger('fee_minor')->default(0);
            $table->unsignedBigInteger('min_order_minor')->default(0);
            $table->unsignedBigInteger('free_over_minor')->nullable();
            $table->unsignedSmallInteger('eta_minutes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('priority')->default(0)->comment('Lowest wins when zones overlap');
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
            $table->index(['tenant_id', 'branch_id', 'is_active', 'priority'], 'delivery_zones_lookup');
        });

        Schema::create('dining_areas', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('name', 96);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
        });

        Schema::create('dining_tables', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            TenantSchema::belongsTo($table, 'dining_area_id', 'dining_areas', nullable: true);
            $table->string('name', 48);
            $table->unsignedTinyInteger('seats')->default(2);
            $table->string('status', 16)->default('available');
            $table->string('qr_token', 40)->unique()->comment('Rotating it invalidates printed codes');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
            $table->index(['tenant_id', 'branch_id', 'is_active']);
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            TenantSchema::belongsTo($table, 'customer_id', 'customers', nullable: true);
            TenantSchema::belongsTo($table, 'dining_table_id', 'dining_tables', nullable: true);
            $table->string('status', 16)->default('pending');
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 32);
            $table->unsignedSmallInteger('party_size');
            $table->dateTime('starts_at')->comment('UTC');
            $table->dateTime('ends_at')->comment('UTC');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id', 'starts_at']);
            $table->index(['tenant_id', 'dining_table_id', 'starts_at', 'ends_at'], 'reservations_overlap');
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('code', 40);
            $table->string('type', 16);
            $table->decimal('percent', 5, 2)->nullable();
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->unsignedBigInteger('max_discount_minor')->nullable();
            $table->unsignedBigInteger('min_order_minor')->default(0);
            $table->json('order_types')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('max_uses_per_customer')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('pos_sessions', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->foreignId('opened_by_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('opening_float_minor')->default(0);
            $table->unsignedBigInteger('expected_cash_minor')->nullable();
            $table->unsignedBigInteger('counted_cash_minor')->nullable();
            $table->dateTime('opened_at');
            $table->dateTime('closed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            TenantSchema::referencable($table);
            $table->index(['tenant_id', 'branch_id', 'closed_at']);
        });

        DB::statement("alter table delivery_zones add constraint delivery_zones_shape check ((type = 'radius' and radius_meters is not null) or (type = 'polygon' and polygon is not null))");
        DB::statement('alter table reservations add constraint reservations_period check (ends_at > starts_at and party_size > 0)');
        DB::statement("alter table coupons add constraint coupons_value check ((type = 'percentage' and percent is not null and percent > 0 and percent <= 100) or (type = 'fixed_amount' and amount_minor is not null and amount_minor > 0) or type = 'free_delivery')");
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sessions');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('dining_tables');
        Schema::dropIfExists('dining_areas');
        Schema::dropIfExists('delivery_zones');
    }
};
