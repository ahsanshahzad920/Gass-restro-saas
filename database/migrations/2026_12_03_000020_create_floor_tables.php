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
        Schema::create('floors', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('name', 64);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
        });

        Schema::table('dining_areas', function (Blueprint $table) {
            TenantSchema::belongsTo($table, 'floor_id', 'floors', nullable: true);
        });

        Schema::table('dining_tables', function (Blueprint $table) {
            $table->string('shape', 12)->default('square')->after('seats');
            $table->unsignedSmallInteger('pos_x')->default(0)->after('shape')->comment('Floor plan position, 0-100');
            $table->unsignedSmallInteger('pos_y')->default(0)->after('pos_x');
        });

        Schema::create('table_merges', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            TenantSchema::belongsTo($table, 'primary_table_id', 'dining_tables');
            $table->json('table_ids')->comment('Every table in the merge, the primary included');
            $table->foreignId('merged_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('merged_at');
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('table_blocks', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'dining_table_id', 'dining_tables');
            $table->unsignedBigInteger('reservation_id')->nullable()->comment('Set when a booking holds the table');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('reason', 160)->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'dining_table_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('table_blocks');
        Schema::dropIfExists('table_merges');
        Schema::table('dining_tables', fn (Blueprint $table) => $table->dropColumn(['shape', 'pos_x', 'pos_y']));
        Schema::table('dining_areas', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'floor_id']);
            $table->dropColumn('floor_id');
        });
        Schema::dropIfExists('floors');
    }
};
