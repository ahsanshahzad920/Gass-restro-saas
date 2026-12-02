<?php

declare(strict_types=1);

use App\Models\PlatformGateway;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A gateway is offered only after its credentials are saved and "Test connection" passed.
 * Existing gateways start untested and switched off, so nothing is offered until someone tests it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_gateways', function (Blueprint $table): void {
            $table->timestamp('last_tested_at')->nullable();
            $table->boolean('last_test_ok')->default(false);
            $table->boolean('is_enabled')->default(false)->change();
        });
        PlatformGateway::query()->update(['is_enabled' => false]);
    }

    public function down(): void
    {
        Schema::table('platform_gateways', fn (Blueprint $table) => $table->dropColumn(['last_tested_at', 'last_test_ok']));
    }
};
