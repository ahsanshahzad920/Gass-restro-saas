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
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('daily_number')->nullable()->after('number')->comment('Per branch per business day, for people (#08)');
            $table->date('business_date')->nullable()->after('daily_number');
            $table->string('reference', 24)->nullable()->after('business_date');
            $table->string('external_source', 24)->nullable()->after('channel')->comment('uber_eats and other delivery apps');
            $table->string('external_id', 64)->nullable()->after('external_source');

            $table->unique(['tenant_id', 'reference']);
            $table->unique(['tenant_id', 'external_source', 'external_id']);
            $table->index(['tenant_id', 'branch_id', 'business_date']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('kitchen_status', 16)->default('new')->after('kitchen_station')->comment('new, preparing, ready');
            $table->dateTime('started_at')->nullable()->after('kitchen_status');
            $table->unsignedBigInteger('tax_id')->nullable()->after('tax_rate')->comment('Snapshot reference only; name and rate are copied');
        });

        Schema::table('order_refunds', function (Blueprint $table) {
            $table->unsignedBigInteger('reason_id')->nullable()->after('reason');
        });

        Schema::create('day_closes', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->date('business_date');
            $table->json('totals');
            $table->bigInteger('expected_cash_minor');
            $table->bigInteger('counted_cash_minor');
            $table->string('notes', 500)->nullable();
            $table->foreignId('closed_by_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('closed_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'branch_id', 'business_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('day_closes');
        Schema::table('order_refunds', fn (Blueprint $table) => $table->dropColumn('reason_id'));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn(['kitchen_status', 'started_at', 'tax_id']));
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'reference']);
            $table->dropUnique(['tenant_id', 'external_source', 'external_id']);
            $table->dropIndex(['tenant_id', 'branch_id', 'business_date']);
            $table->dropColumn(['daily_number', 'business_date', 'reference', 'external_source', 'external_id']);
        });
    }
};
