<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('require_staff_two_factor')->default(false)->after('onboarding_step');
            $table->timestamp('submitted_at')->nullable()->after('went_live_at');
            $table->timestamp('rejected_at')->nullable()->after('approved_at');
            $table->string('rejection_reason', 500)->nullable()->after('rejected_at');
        });

        // Subdomains are derived from tenants.slug, so this table now holds custom domains only.
        // An unverified claim must not reserve a hostname: only verified rows are globally unique.
        Schema::table('domains', function (Blueprint $table) {
            $table->dropUnique(['domain']);
            $table->dropColumn('type');
        });

        Schema::table('domains', function (Blueprint $table) {
            $table->string('dns_status', 16)->default('pending')->after('verification_token');
            $table->string('dns_error')->nullable()->after('dns_status');
            $table->unsignedSmallInteger('check_count')->default(0)->after('dns_error');
            $table->unsignedSmallInteger('failure_count')->default(0)->after('check_count');
            $table->string('verified_domain')->nullable()->virtualAs('if(verified_at is null, null, domain)');
            $table->unique('verified_domain');
            $table->unique(['tenant_id', 'domain']);
            $table->index(['domain', 'verified_at']);
            $table->index(['dns_status', 'last_checked_at']);
        });

        Schema::table('staff_invitations', function (Blueprint $table) {
            $table->timestamp('revoked_at')->nullable()->after('accepted_at');
        });

        Schema::table('activity_log', function (Blueprint $table) {
            $table->foreignId('impersonator_id')->nullable()->after('tenant_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->dropConstrainedForeignId('impersonator_id');
        });

        Schema::table('staff_invitations', function (Blueprint $table) {
            $table->dropColumn('revoked_at');
        });

        Schema::table('domains', function (Blueprint $table) {
            $table->dropUnique(['verified_domain']);
            $table->dropColumn('verified_domain');
            $table->index('tenant_id');
            $table->dropUnique(['tenant_id', 'domain']);
            $table->dropIndex(['domain', 'verified_at']);
            $table->dropIndex(['dns_status', 'last_checked_at']);
            $table->dropColumn(['dns_status', 'dns_error', 'check_count', 'failure_count']);
            $table->string('type', 16)->default('custom');
            $table->unique('domain');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['require_staff_two_factor', 'submitted_at', 'rejected_at', 'rejection_reason']);
        });
    }
};
