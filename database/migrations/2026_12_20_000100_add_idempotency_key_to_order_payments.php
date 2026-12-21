<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotency for POS payments: a client-generated key makes a double tap or a retry
 * return the same payment instead of charging twice. Backed by a DB unique constraint
 * (tenant_id + idempotency_key), not just a cache. NULL keys repeat freely (MySQL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_payments', function (Blueprint $table): void {
            $table->string('idempotency_key', 64)->nullable()->after('gateway_reference');
            $table->unique(['tenant_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::table('order_payments', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'idempotency_key']);
            $table->dropColumn('idempotency_key');
        });
    }
};
