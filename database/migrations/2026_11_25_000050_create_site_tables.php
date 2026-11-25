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
        Schema::create('tenant_sites', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->json('tagline')->nullable();
            $table->json('about')->nullable();
            $table->json('theme')->nullable()->comment('Colour and font overrides of template tokens');
            $table->json('sections')->nullable()->comment('Section order and visibility');
            $table->json('hero')->nullable();
            $table->json('seo')->nullable();
            $table->json('social_links')->nullable();
            $table->json('locales')->nullable()->comment('Languages offered on the public site');
            $table->json('ordering')->nullable()->comment('Tips, service fee, checkout rules');
            $table->json('receipt')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->unique('tenant_id');
        });

        Schema::create('tenant_gateways', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('gateway', 24);
            $table->boolean('is_enabled')->default(false);
            $table->boolean('is_test_mode')->default(true);
            $table->text('credentials')->nullable()->comment('Encrypted');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'gateway']);
        });

        Schema::create('opening_hours', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches', cascade: true);
            $table->string('service', 16)->default('all')->comment('all, delivery, pickup or dine_in');
            $table->unsignedTinyInteger('weekday')->comment('ISO: 1 Monday to 7 Sunday');
            $table->time('opens_at');
            $table->time('closes_at')->comment('Earlier than opens_at means after midnight');
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id', 'weekday']);
        });

        Schema::create('special_hours', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches', cascade: true);
            $table->date('date');
            $table->boolean('is_closed')->default(false);
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id', 'date']);
        });

        Schema::create('tenant_pages', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('slug', 96);
            $table->json('title');
            $table->json('body')->nullable();
            $table->boolean('is_published')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'slug']);
        });

        Schema::create('gallery_images', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->json('caption')->nullable();
            $table->boolean('is_visible')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'is_visible', 'sort']);
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('name');
            $table->string('email');
            $table->string('phone', 32)->nullable();
            $table->text('message');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'read_at', 'created_at']);
        });

        Schema::create('tenant_counters', function (Blueprint $table) {
            TenantSchema::owned($table);
            $table->string('name', 32)->comment('Row-locked sequence, for example order_number');
            $table->unsignedBigInteger('value')->default(0);
            $table->primary(['tenant_id', 'name']);
        });

        DB::statement('alter table opening_hours add constraint opening_hours_weekday check (weekday between 1 and 7)');
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_counters');
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('gallery_images');
        Schema::dropIfExists('tenant_pages');
        Schema::dropIfExists('special_hours');
        Schema::dropIfExists('opening_hours');
        Schema::dropIfExists('tenant_gateways');
        Schema::dropIfExists('tenant_sites');
    }
};
