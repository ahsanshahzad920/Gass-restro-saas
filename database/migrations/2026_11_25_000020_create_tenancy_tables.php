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
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->string('name');
            $table->string('slug', 63)->unique()->comment('Subdomain label');
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('template_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 16)->default('pending');
            $table->char('currency_code', 3)->default('USD');
            $table->string('locale', 12)->default('en');
            $table->string('timezone', 64)->default('UTC');
            $table->char('country_code', 2)->nullable();
            $table->string('cuisine', 64)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->unsignedSmallInteger('featured_sort')->default(0);
            $table->unsignedTinyInteger('onboarding_step')->default(1);
            $table->timestamp('onboarded_at')->nullable();
            $table->timestamp('went_live_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason')->nullable();
            $table->json('data')->nullable()->comment('stancl/tenancy virtual columns');
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['status', 'created_at']);
            $table->index(['is_featured', 'status', 'featured_sort']);
        });

        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('domain')->unique();
            $table->string('type', 16)->default('subdomain');
            $table->boolean('is_primary')->default(false);
            $table->string('verification_token', 64)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('ssl_status', 16)->default('pending');
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            // NULL unless primary, so the unique key allows at most one primary per tenant.
            $table->unsignedBigInteger('primary_guard')->nullable()->virtualAs('if(is_primary, tenant_id, null)');
            $table->unique('primary_guard');
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            TenantSchema::owned($table);
            $table->string('name');
            $table->string('slug', 63);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city', 96)->nullable();
            $table->string('region', 96)->nullable();
            $table->string('postal_code', 24)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('accepts_delivery')->default(true);
            $table->boolean('accepts_pickup')->default(true);
            $table->boolean('accepts_dine_in')->default(false);
            $table->boolean('accepts_reservations')->default(false);
            $table->unsignedSmallInteger('default_prep_minutes')->default(20);
            $table->dateTime('paused_until')->nullable()->comment('Temporarily stop taking orders');
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
            $table->unique(['tenant_id', 'slug']);
            $table->unsignedBigInteger('default_guard')->nullable()->virtualAs('if(is_default and deleted_at is null, tenant_id, null)');
            $table->unique('default_guard');
        });

        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            TenantSchema::belongsTo($table, 'branch_id', 'branches', nullable: true);
            $table->string('status', 16)->default('active');
            $table->string('pos_pin')->nullable()->comment('Hashed');
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id']);
        });

        Schema::create('staff_invitations', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->foreignId('invited_by_id')->constrained('users')->restrictOnDelete();
            $table->string('email');
            $table->string('role', 64);
            $table->string('token_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invitations');
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('domains');
        Schema::dropIfExists('tenants');
    }
};
