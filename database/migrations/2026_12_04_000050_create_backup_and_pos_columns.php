<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Platform database backups with an integrity hash, so a restore never uses a damaged file.
        Schema::create('platform_backups', function (Blueprint $table) {
            $table->id();
            $table->string('disk', 32);
            $table->string('path')->unique();
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->string('kind', 10)->default('scheduled')->comment('scheduled, manual, safety');
            $table->dateTime('restored_at')->nullable();
            $table->foreignId('restored_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('data_exports', function (Blueprint $table) {
            $table->char('sha256', 64)->nullable()->after('path');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('waiter_id')->nullable()->after('created_by_id')->constrained('users')->nullOnDelete();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedTinyInteger('batch')->default(1)->after('order_id')->comment('Round of the order; each new round is a new kitchen ticket');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('batch'));
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['waiter_id']);
            $table->dropColumn('waiter_id');
        });
        Schema::table('data_exports', fn (Blueprint $table) => $table->dropColumn('sha256'));
        Schema::dropIfExists('platform_backups');
    }
};
