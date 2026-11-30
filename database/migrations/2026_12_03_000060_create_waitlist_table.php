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
        Schema::create('waitlist_entries', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('name', 80);
            $table->string('phone', 32)->nullable();
            $table->unsignedTinyInteger('party_size');
            $table->unsignedSmallInteger('quoted_minutes')->nullable();
            $table->string('status', 12)->default('waiting')->comment('waiting, notified, seated, left');
            $table->unsignedBigInteger('dining_table_id')->nullable();
            $table->string('notes', 200)->nullable();
            $table->dateTime('notified_at')->nullable();
            $table->dateTime('seated_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waitlist_entries');
    }
};
