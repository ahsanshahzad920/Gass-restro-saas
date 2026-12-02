<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SaaS billing on top of the original billing tables (plans, plan_prices, subscriptions, invoices,
 * subscription_payments, platform_gateways, usage_counters, webhook_events): only the missing columns
 * and the platform-level tables (feature catalogue, plan coupons, signups, announcements).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->json('description')->nullable()->after('tagline');
            $table->json('gateway_ids')->nullable()->after('features')->comment('Gateway => external product id');
        });

        // The feature catalogue: what a plan can switch on or limit, in the order the pricing table shows it.
        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique()->comment('module.{key} or a UsageMetric value');
            $table->string('type', 8)->default('flag')->comment('flag or limit');
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('group', 32)->default('general');
            $table->boolean('is_public')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        // Discounts on subscriptions. Restaurant coupons for food orders stay in "coupons" (tenant-owned).
        Schema::create('platform_coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->string('type', 8)->comment('percent or amount');
            $table->decimal('percent', 5, 2)->nullable();
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->char('currency_code', 3)->nullable();
            $table->string('duration', 12)->default('once')->comment('once, repeating, forever');
            $table->unsignedSmallInteger('duration_months')->nullable();
            $table->json('plan_ids')->nullable()->comment('NULL means every plan');
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->unsignedInteger('redeemed_count')->default(0);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('gateway_ids')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('platform_coupon_id')->nullable()->after('amount_minor')->constrained()->nullOnDelete();
            $table->foreignId('pending_plan_price_id')->nullable()->after('plan_price_id')->constrained('plan_prices')->nullOnDelete()
                ->comment('Downgrade applied at the end of the period');
            $table->dateTime('grace_ends_at')->nullable()->after('cancel_at_period_end');
            $table->unsignedTinyInteger('failed_attempts')->default(0)->after('grace_ends_at');
            $table->string('cancel_reason')->nullable()->after('canceled_at');
            $table->timestamp('trial_reminded_at')->nullable();
        });

        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('refunded_minor')->default(0)->after('amount_minor');
            $table->dateTime('refunded_at')->nullable()->after('paid_at');
        });

        // One row per /signup visitor, so abandoned checkouts can be followed up and cleaned.
        Schema::create('signups', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->string('email');
            $table->string('name')->nullable();
            $table->string('restaurant')->nullable();
            $table->string('slug', 63)->nullable();
            $table->foreignId('plan_price_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gateway', 24)->nullable();
            $table->string('status', 16)->default('started')->comment('started, checkout, completed, abandoned');
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'updated_at']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->string('tone', 12)->default('info');
            $table->json('plan_ids')->nullable()->comment('NULL means every restaurant');
            $table->boolean('send_email')->default(false);
            $table->timestamp('emailed_at')->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('signups');
        Schema::table('subscription_payments', fn (Blueprint $table) => $table->dropColumn(['refunded_minor', 'refunded_at']));
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('platform_coupon_id');
            $table->dropConstrainedForeignId('pending_plan_price_id');
            $table->dropColumn(['grace_ends_at', 'failed_attempts', 'cancel_reason', 'trial_reminded_at']);
        });
        Schema::dropIfExists('platform_coupons');
        Schema::dropIfExists('plan_features');
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn(['description', 'gateway_ids']));
    }
};
