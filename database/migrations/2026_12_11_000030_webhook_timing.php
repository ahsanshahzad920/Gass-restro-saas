<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How long each billing webhook took to process (shown on Platform › Webhook events). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_events', function (Blueprint $table) {
            $table->unsignedInteger('processing_ms')->nullable()->after('attempts');
        });
    }

    public function down(): void
    {
        Schema::table('webhook_events', fn (Blueprint $table) => $table->dropColumn('processing_ms'));
    }
};
