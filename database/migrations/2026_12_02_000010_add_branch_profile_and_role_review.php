<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A unique PIN lets a "PIN already taken" answer reveal a colleague's PIN. Staff pick their tile first.
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'pos_pin']);
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->string('timezone', 64)->nullable()->after('is_active')->comment('NULL uses the restaurant timezone');
            $table->time('business_day_cutoff')->default('04:00:00')->after('timezone');
            $table->string('tax_number', 32)->nullable()->after('business_day_cutoff')->comment('ABN in Australia');
            $table->text('receipt_header')->nullable()->after('tax_number');
            $table->text('receipt_footer')->nullable()->after('receipt_header');
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->string('based_on', 64)->nullable()->after('guard_name')->comment('Default role this one was copied from');
            $table->dateTime('permissions_reviewed_at')->nullable()->after('based_on');
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['based_on', 'permissions_reviewed_at']);
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['timezone', 'business_day_cutoff', 'tax_number', 'receipt_header', 'receipt_footer']);
        });

        Schema::table('memberships', function (Blueprint $table) {
            $table->unique(['tenant_id', 'pos_pin']);
        });
    }
};
