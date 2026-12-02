<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Users and roles created by automated checks are flagged so they can be cleaned up. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('is_test')->default(false)->after('must_change_password'));
        Schema::table('roles', fn (Blueprint $table) => $table->boolean('is_test')->default(false)->after('is_system'));
    }

    public function down(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn('is_test'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_test'));
    }
};
