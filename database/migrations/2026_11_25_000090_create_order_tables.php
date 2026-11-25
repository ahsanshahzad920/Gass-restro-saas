<?php

declare(strict_types=1);

use App\Support\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            TenantSchema::belongsTo($table, 'customer_id', 'customers', nullable: true);
            TenantSchema::belongsTo($table, 'dining_table_id', 'dining_tables', nullable: true);
            TenantSchema::belongsTo($table, 'delivery_zone_id', 'delivery_zones', nullable: true);
            TenantSchema::belongsTo($table, 'coupon_id', 'coupons', nullable: true);
            TenantSchema::belongsTo($table, 'pos_session_id', 'pos_sessions', nullable: true);
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('number')->comment('Sequential per tenant, for people');
            $table->string('idempotency_key', 64)->nullable();
            $table->string('type', 16);
            $table->string('channel', 16)->default('website');
            $table->string('status', 24);
            $table->string('payment_status', 24)->default('pending');
            $table->string('payment_gateway', 24)->nullable();
            $table->string('customer_name');
            $table->string('customer_email')->nullable();
            $table->string('customer_phone', 32)->nullable();
            $table->json('delivery_address')->nullable()->comment('Snapshot');
            $table->decimal('delivery_latitude', 10, 7)->nullable();
            $table->decimal('delivery_longitude', 10, 7)->nullable();
            $table->string('table_name', 48)->nullable()->comment('Snapshot');
            $table->string('coupon_code', 40)->nullable()->comment('Snapshot');
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0)->comment('Added on top');
            $table->unsignedBigInteger('tax_included_minor')->default(0)->comment('Already inside prices');
            $table->unsignedBigInteger('delivery_fee_minor')->default(0);
            $table->unsignedBigInteger('service_fee_minor')->default(0);
            $table->unsignedBigInteger('tip_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->unsignedBigInteger('refunded_minor')->default(0);
            $table->text('notes')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->string('locale', 12)->default('en');
            $table->dateTime('scheduled_for')->nullable();
            $table->dateTime('estimated_ready_at')->nullable();
            $table->dateTime('placed_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();

            TenantSchema::referencable($table);
            $table->unique(['tenant_id', 'number']);
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['tenant_id', 'branch_id', 'status', 'created_at'], 'orders_board');
            $table->index(['tenant_id', 'customer_id', 'created_at']);
            $table->index(['tenant_id', 'placed_at']);
            $table->index(['placed_at', 'status'], 'orders_platform_volume');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'order_id', 'orders', cascade: true);
            TenantSchema::belongsTo($table, 'menu_item_id', 'menu_items', nullable: true);
            TenantSchema::belongsTo($table, 'menu_item_variation_id', 'menu_item_variations', nullable: true);
            $table->string('name')->comment('Snapshot');
            $table->string('variation_name')->nullable()->comment('Snapshot');
            $table->string('category_name')->nullable()->comment('Snapshot, used by reports');
            $table->string('kitchen_station', 48)->nullable();
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('unit_price_minor')->comment('Base price without add-ons');
            $table->unsignedBigInteger('addons_minor')->default(0)->comment('Add-ons per unit');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->decimal('tax_rate', 7, 4)->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->string('notes')->nullable();
            $table->dateTime('prepared_at')->nullable()->comment('Ticked off on the kitchen display');
            $table->timestamps();

            TenantSchema::referencable($table);
            $table->index(['tenant_id', 'menu_item_id', 'created_at']);
        });

        Schema::create('order_item_addons', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'order_item_id', 'order_items', cascade: true);
            TenantSchema::belongsTo($table, 'addon_id', 'addons', nullable: true);
            $table->string('group_name')->comment('Snapshot');
            $table->string('name')->comment('Snapshot');
            $table->unsignedTinyInteger('quantity')->default(1);
            $table->unsignedBigInteger('price_minor')->comment('Each');
            $table->timestamps();
        });

        Schema::create('order_taxes', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'order_id', 'orders', cascade: true);
            $table->string('name', 64);
            $table->decimal('rate', 7, 4);
            $table->boolean('is_inclusive');
            $table->unsignedBigInteger('taxable_minor');
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'order_id', 'orders', cascade: true);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'order_id', 'created_at']);
        });

        Schema::create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'order_id', 'orders');
            $table->string('gateway', 24);
            $table->string('gateway_reference')->nullable();
            $table->string('method', 32)->nullable()->comment('card, cash, wallet');
            $table->string('status', 24)->default('pending');
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('tendered_minor')->nullable()->comment('Cash handed over');
            $table->string('failure_reason')->nullable();
            $table->json('meta')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();

            TenantSchema::referencable($table);
            $table->unique(['tenant_id', 'gateway', 'gateway_reference']);
            $table->index(['tenant_id', 'status', 'paid_at']);
        });

        Schema::create('order_refunds', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'order_payment_id', 'order_payments');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gateway_reference')->nullable();
            $table->string('status', 16)->default('pending');
            $table->unsignedBigInteger('amount_minor');
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'coupon_id', 'coupons');
            TenantSchema::belongsTo($table, 'order_id', 'orders');
            TenantSchema::belongsTo($table, 'customer_id', 'customers', nullable: true);
            $table->unsignedBigInteger('discount_minor');
            $table->timestamps();

            $table->unique(['tenant_id', 'order_id']);
            $table->index(['tenant_id', 'coupon_id', 'customer_id']);
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'customer_id', 'customers', nullable: true);
            TenantSchema::belongsTo($table, 'order_id', 'orders', nullable: true);
            TenantSchema::belongsTo($table, 'menu_item_id', 'menu_items', nullable: true);
            $table->string('author_name');
            $table->unsignedTinyInteger('rating');
            $table->text('body')->nullable();
            $table->text('reply')->nullable();
            $table->string('status', 16)->default('pending');
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'created_at']);
        });

        DB::statement('alter table order_items add constraint order_items_quantity check (quantity > 0)');
        DB::statement('alter table reviews add constraint reviews_rating check (rating between 1 and 5)');
        DB::statement('alter table orders add constraint orders_refund_limit check (refunded_minor <= total_minor)');
        DB::statement('alter table orders add constraint orders_total check (total_minor + discount_minor = subtotal_minor + tax_minor + delivery_fee_minor + service_fee_minor + tip_minor)');
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('order_refunds');
        Schema::dropIfExists('order_payments');
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_taxes');
        Schema::dropIfExists('order_item_addons');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
