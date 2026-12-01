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
        Schema::table('coupons', function (Blueprint $table) {
            $table->string('kind', 12)->default('voucher')->after('id')->comment('voucher (needs a code), promotion (automatic by day and time), manual (chosen at the till)');
            $table->string('name', 96)->nullable()->after('code');
            $table->json('rules')->nullable()->after('order_types')->comment('weekdays, from, until, category_ids, product_ids');
        });

        Schema::create('voucher_codes', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'coupon_id', 'coupons', cascade: true);
            $table->string('code', 40);
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('loyalty_programs', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('name', 96);
            $table->decimal('points_per_unit', 8, 2)->default(1)->comment('Points per one unit of currency spent (A$1)');
            $table->unsignedSmallInteger('expiry_days')->nullable()->comment('NULL means points never expire');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            TenantSchema::referencable($table);
        });

        Schema::create('loyalty_tiers', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'loyalty_program_id', 'loyalty_programs', cascade: true);
            $table->string('name', 64);
            $table->unsignedInteger('min_points')->comment('Lifetime points needed');
            $table->decimal('multiplier', 4, 2)->default(1);
            $table->timestamps();

            TenantSchema::referencable($table);
        });

        Schema::create('loyalty_rewards', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'loyalty_program_id', 'loyalty_programs', cascade: true);
            $table->string('name', 96);
            $table->string('type', 12)->comment('amount, percent, free_item');
            $table->unsignedInteger('value')->default(0)->comment('Minor units for amount, whole percent for percent');
            $table->unsignedBigInteger('menu_item_id')->nullable();
            $table->unsignedInteger('points_cost');
            $table->unsignedBigInteger('min_tier_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            TenantSchema::referencable($table);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->integer('points_balance')->default(0)->after('total_spent_minor');
            $table->unsignedInteger('lifetime_points')->default(0)->after('points_balance');
            $table->unsignedBigInteger('loyalty_tier_id')->nullable()->after('lifetime_points');
        });

        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'customer_id', 'customers');
            $table->unsignedBigInteger('loyalty_program_id')->nullable();
            $table->string('type', 10)->comment('earn, redeem, expire, adjust');
            $table->integer('points');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('loyalty_reward_id')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('expired_at')->nullable()->comment('Set on an earn line once its leftover points expired');
            $table->string('note', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'order_id', 'type'], 'loyalty_once_per_order');
            $table->index(['tenant_id', 'customer_id', 'created_at']);
        });

        Schema::create('gift_card_batches', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('name', 96);
            $table->string('prefix', 8)->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('value_minor');
            $table->date('expires_on')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            TenantSchema::referencable($table);
        });

        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->unsignedBigInteger('gift_card_batch_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('code', 24);
            $table->unsignedBigInteger('initial_minor');
            $table->unsignedBigInteger('balance_minor');
            $table->date('expires_on')->nullable();
            $table->string('status', 10)->default('active')->comment('active, used, expired, void');
            $table->timestamps();

            TenantSchema::referencable($table);
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('gift_card_transactions', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'gift_card_id', 'gift_cards');
            $table->string('type', 10)->comment('issue, redeem, refund, adjust');
            $table->bigInteger('amount_minor')->comment('Positive adds to the balance');
            $table->bigInteger('balance_after');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['gift_card_transactions', 'gift_cards', 'gift_card_batches', 'loyalty_transactions', 'loyalty_rewards', 'loyalty_tiers', 'loyalty_programs', 'voucher_codes'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['points_balance', 'lifetime_points', 'loyalty_tier_id']));
        Schema::table('coupons', fn (Blueprint $table) => $table->dropColumn(['kind', 'name', 'rules']));
    }
};
