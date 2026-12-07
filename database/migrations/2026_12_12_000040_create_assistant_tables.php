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
        // AI ordering assistant on the restaurant website. Every row belongs to one restaurant.
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            TenantSchema::owned($table);
            TenantSchema::referencable($table);
            TenantSchema::belongsTo($table, 'customer_id', 'customers', nullable: true);
            $table->char('session_hash', 64)->comment('SHA-256 of a random token kept in the guest session');
            $table->string('status', 16)->default('active')->comment('active, handed_off, closed');
            $table->string('stage', 24)->default('collecting');
            $table->text('summary')->nullable()->comment('Rolling summary of older messages');
            $table->string('locale', 12)->nullable();
            $table->unsignedInteger('message_count')->default(0);
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'session_hash']);
            $table->index(['tenant_id', 'last_activity_at']);
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'ai_conversation_id', 'ai_conversations', cascade: true);
            $table->string('role', 12)->comment('user, assistant');
            $table->json('content')->comment('API content blocks: text, tool_use, tool_result');
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'role', 'created_at']);
        });

        Schema::create('ai_drafts', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'ai_conversation_id', 'ai_conversations', cascade: true);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            TenantSchema::belongsTo($table, 'order_id', 'orders', nullable: true);
            $table->string('status', 24)->default('collecting');
            $table->unsignedInteger('version')->default(1)->comment('Bumped on every change; Confirm must name the version it showed');
            $table->string('order_type', 16)->default('pickup');
            $table->json('lines')->nullable()->comment('Same shape as PlaceOrder lines');
            $table->json('contact')->nullable()->comment('name, phone, notes, table');
            $table->string('voucher_code', 40)->nullable();
            $table->json('quote')->nullable()->comment('Last server-side quote shown to the customer');
            $table->string('failure_reason', 255)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'expires_at']);
        });

        Schema::create('ai_events', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'ai_conversation_id', 'ai_conversations', cascade: true);
            $table->string('type', 32)->comment('message, draft_created, confirmed, submitted, handoff, upsell_shown, upsell_accepted, abandoned, error');
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['tenant_id', 'type', 'created_at']);
        });

        Schema::create('customer_preferences', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'customer_id', 'customers', cascade: true);
            $table->string('key', 32)->comment('favourite_item, spice_level, size, addon, dietary, order_type');
            $table->json('value');
            $table->string('source', 12)->comment('stated or inferred; inferred values are suggestions, never facts');
            $table->decimal('confidence', 3, 2)->default(1);
            $table->string('evidence', 255)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'customer_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_preferences');
        Schema::dropIfExists('ai_events');
        Schema::dropIfExists('ai_drafts');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
    }
};
