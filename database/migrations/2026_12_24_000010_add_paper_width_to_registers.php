<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each register prints to its own thermal printer, which may be 80mm or 58mm. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registers', function (Blueprint $table): void {
            $table->unsignedSmallInteger('paper_width')->default(80)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('registers', function (Blueprint $table): void {
            $table->dropColumn('paper_width');
        });
    }
};
