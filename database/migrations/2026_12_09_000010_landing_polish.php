<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Landing page: "is_featured" (only ever used by the landing page) becomes show_on_landing; demo restaurants are flagged. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->renameColumn('is_featured', 'show_on_landing');
            $table->boolean('is_demo')->default(false)->after('cuisine');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('is_demo');
            $table->renameColumn('show_on_landing', 'is_featured');
        });
    }
};
