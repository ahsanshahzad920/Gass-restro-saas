<?php

declare(strict_types=1);

use App\Support\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->json('name');
            $table->json('tagline')->nullable();
            $table->json('limits')->comment('UsageMetric => int, null means unlimited');
            $table->json('features')->comment('Feature flag => bool');
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->boolean('is_popular')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'sort']);
        });

        Schema::create('plan_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('interval', 16);
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->json('gateway_ids')->nullable()->comment('Gateway => external price id');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->unique(['plan_id', 'interval', 'currency_code']);
        });

        Schema::create('plan_template', function (Blueprint $table) {
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->constrained()->cascadeOnDelete();
            $table->primary(['plan_id', 'template_id']);
        });

        Schema::create('platform_gateways', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 24)->unique();
            $table->boolean('is_enabled')->default(false);
            $table->boolean('is_test_mode')->default(true);
            $table->text('credentials')->nullable()->comment('Encrypted');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            TenantSchema::owned($table);
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_price_id')->constrained()->restrictOnDelete();
            $table->string('status', 16);
            $table->string('interval', 16);
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('amount_minor')->comment('Price locked in at purchase');
            $table->string('gateway', 24);
            $table->string('gateway_customer_id')->nullable();
            $table->string('gateway_subscription_id')->nullable();
            $table->dateTime('trial_ends_at')->nullable();
            $table->dateTime('current_period_starts_at')->nullable();
            $table->dateTime('current_period_ends_at')->nullable()->comment('NULL for lifetime');
            $table->boolean('cancel_at_period_end')->default(false);
            $table->dateTime('canceled_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();

            TenantSchema::referencable($table);
            $table->unique(['gateway', 'gateway_subscription_id']);
            $table->index(['status', 'current_period_ends_at']);
            $table->unsignedBigInteger('live_guard')->nullable()
                ->virtualAs("if(status in ('trialing','active','past_due'), tenant_id, null)")
                ->comment('At most one live subscription per tenant');
            $table->unique('live_guard');
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'subscription_id', 'subscriptions', nullable: true);
            $table->string('number', 32)->unique();
            $table->string('status', 16)->default('draft');
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->json('billing_details')->comment('Snapshot of name, address and tax id');
            $table->dateTime('issued_at')->nullable();
            $table->dateTime('due_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();

            TenantSchema::referencable($table);
            $table->index(['tenant_id', 'status', 'issued_at']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'invoice_id', 'invoices', cascade: true);
            $table->string('description');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->bigInteger('unit_minor')->comment('Negative for proration credits');
            $table->bigInteger('total_minor');
            $table->timestamps();
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'subscription_id', 'subscriptions');
            TenantSchema::belongsTo($table, 'invoice_id', 'invoices', nullable: true);
            $table->string('gateway', 24);
            $table->string('gateway_reference')->nullable();
            $table->string('status', 24)->default('pending');
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->string('failure_reason')->nullable();
            $table->string('offline_reference')->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'gateway_reference']);
            $table->index(['status', 'paid_at']);
        });

        Schema::create('usage_counters', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('metric', 32);
            $table->string('period', 10)->default('all')->comment('YYYY-MM for monthly metrics, otherwise all');
            $table->unsignedBigInteger('used')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'metric', 'period']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('scope', 40)->comment('platform, or tenant:{id}');
            $table->string('gateway', 24);
            $table->string('event_id');
            $table->string('event_type', 96);
            $table->string('status', 16)->default('received');
            $table->json('payload');
            $table->text('error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['scope', 'gateway', 'event_id'], 'webhook_events_idempotency');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('usage_counters');
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('platform_gateways');
        Schema::dropIfExists('plan_template');
        Schema::dropIfExists('plan_prices');
        Schema::dropIfExists('plans');
    }
};
