<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Products shown in the "Flexible prices" band (set meals, thalis, combos).
        Schema::table('menu_items', function (Blueprint $table) {
            $table->boolean('is_set_meal')->default(false)->after('is_featured');
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', fn (Blueprint $table) => $table->dropColumn('is_set_meal'));
    }
};
