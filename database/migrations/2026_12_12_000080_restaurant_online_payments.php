<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each restaurant's own Stripe / PayPal account: connection status, and the pending online payment of an order. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_gateways', function (Blueprint $table) {
            $table->string('status', 16)->default('not_set')->after('is_test_mode');
            $table->string('account_name')->nullable()->after('status');
            $table->string('webhook_error')->nullable()->after('account_name');
            $table->timestamp('checked_at')->nullable()->after('webhook_error');
        });
        Schema::table('orders', function (Blueprint $table) {
            // Stripe PaymentIntent or PayPal order id while the customer pays.
            $table->string('payment_reference', 100)->nullable()->after('payment_gateway')->index();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('payment_reference'));
        Schema::table('tenant_gateways', fn (Blueprint $table) => $table->dropColumn(['status', 'account_name', 'webhook_error', 'checked_at']));
    }
};
