<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Plan types (standard, complimentary, demo) and a flag for restaurants created by automated checks. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->string('type', 16)->default('standard')->after('key')->comment('standard, complimentary, demo');
        });
        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('is_test')->default(false)->after('is_demo');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('is_test'));
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('type'));
    }
};
