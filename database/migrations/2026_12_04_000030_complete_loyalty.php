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
        Schema::table('loyalty_rewards', function (Blueprint $table) {
            $table->unsignedSmallInteger('validity_days')->nullable()->after('points_cost')->comment('How long a redeemed gift stays usable');
            $table->unsignedBigInteger('target_tier_id')->nullable()->after('min_tier_id')->comment('For tier upgrade rewards');
        });

        Schema::create('loyalty_promotions', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'loyalty_program_id', 'loyalty_programs', cascade: true);
            $table->string('name', 96);
            $table->string('type', 16)->comment('bonus_points, multiplier, category_boost, new_member');
            $table->decimal('value', 8, 2);
            $table->unsignedBigInteger('menu_category_id')->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // A reward a customer has redeemed with points: usable once, until it expires.
        Schema::create('loyalty_gifts', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'customer_id', 'customers');
            TenantSchema::belongsTo($table, 'loyalty_reward_id', 'loyalty_rewards');
            $table->unsignedInteger('points_spent');
            $table->string('status', 10)->default('available')->comment('available, used, expired');
            $table->string('code', 24)->nullable();
            $table->dateTime('valid_until')->nullable();
            $table->dateTime('used_at')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'customer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_gifts');
        Schema::dropIfExists('loyalty_promotions');
        Schema::table('loyalty_rewards', fn (Blueprint $table) => $table->dropColumn(['validity_days', 'target_tier_id']));
    }
};
