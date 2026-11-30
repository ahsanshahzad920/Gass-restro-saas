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
        Schema::create('registers', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('name', 64);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
        });

        Schema::table('pos_sessions', function (Blueprint $table) {
            TenantSchema::belongsTo($table, 'register_id', 'registers', nullable: true);
            $table->bigInteger('variance_minor')->nullable()->after('counted_cash_minor');
        });

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'pos_session_id', 'pos_sessions');
            $table->string('type', 3)->comment('in or out');
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('reason_id')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::table('pos_sessions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'register_id']);
            $table->dropColumn(['register_id', 'variance_minor']);
        });
        Schema::dropIfExists('registers');
    }
};
