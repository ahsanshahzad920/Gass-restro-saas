<?php

declare(strict_types=1);

use App\Models\Domain;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * domains.type: 'custom' (the restaurant's own domain) or 'subdomain' (a host under the central domain).
 * The Platform restaurant page reads it; older rows are backfilled. dns_status/ssl_status get defaults if missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table): void {
            if (! Schema::hasColumn('domains', 'type')) {
                $table->string('type', 16)->default('custom')->after('domain');
            }
            if (! Schema::hasColumn('domains', 'dns_status')) {
                $table->string('dns_status', 20)->default('pending');
            }
            if (! Schema::hasColumn('domains', 'ssl_status')) {
                $table->string('ssl_status', 20)->default('pending');
            }
        });

        $central = (string) config('dinein.central_domain');
        Domain::withoutTenancy()->update(['type' => 'custom']);
        if ($central !== '') {
            Domain::withoutTenancy()->where('domain', 'like', '%.'.$central)->update(['type' => 'subdomain']);
        }
        Domain::withoutTenancy()->whereNull('dns_status')->update(['dns_status' => 'pending']);
        Domain::withoutTenancy()->whereNull('ssl_status')->update(['ssl_status' => 'pending']);
    }

    public function down(): void
    {
        Schema::table('domains', fn (Blueprint $table) => $table->dropColumn('type'));
    }
};
