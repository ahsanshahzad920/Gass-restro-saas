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
        Schema::create('allergens', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique();
            $table->json('name');
            $table->string('icon', 48)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('dietary_tags', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique();
            $table->json('name');
            $table->string('icon', 48)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('taxes', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('name', 64);
            $table->decimal('rate', 7, 4)->comment('Percent, for example 8.8750');
            $table->boolean('is_inclusive')->default(false);
            $table->boolean('is_default')->default(false);
            $table->json('order_types')->nullable()->comment('NULL applies to every order type');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
        });

        Schema::create('menu_categories', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            TenantSchema::owned($table);
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('slug', 96);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
            $table->unique(['tenant_id', 'slug']);
            $table->index(['tenant_id', 'is_active', 'sort']);
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'menu_category_id', 'menu_categories');
            TenantSchema::belongsTo($table, 'tax_id', 'taxes', nullable: true);
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('search_name', 191)->default('')->comment('Default-locale name, maintained by the model');
            $table->string('slug', 120);
            $table->string('sku', 64)->nullable();
            $table->unsignedBigInteger('price_minor');
            $table->unsignedBigInteger('compare_at_minor')->nullable();
            $table->unsignedBigInteger('cost_minor')->nullable();
            $table->unsignedSmallInteger('prep_minutes')->nullable();
            $table->unsignedSmallInteger('calories')->nullable();
            $table->unsignedTinyInteger('spice_level')->default(0);
            $table->string('kitchen_station', 48)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->dateTime('sold_out_until')->nullable();
            $table->unsignedInteger('stock')->nullable()->comment('NULL means not tracked');
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
            $table->unique(['tenant_id', 'slug']);
            $table->unique(['tenant_id', 'sku']);
            $table->index(['tenant_id', 'menu_category_id', 'is_active', 'sort'], 'menu_items_listing');
            $table->index(['tenant_id', 'search_name']);
            $table->index(['tenant_id', 'is_featured', 'is_active']);
        });

        Schema::create('menu_item_variations', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'menu_item_id', 'menu_items', cascade: true);
            $table->json('name');
            $table->string('sku', 64)->nullable();
            $table->unsignedBigInteger('price_minor')->comment('Replaces the item price');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
            $table->index(['tenant_id', 'menu_item_id', 'sort'], 'menu_item_variations_listing');
        });

        Schema::create('addon_groups', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->json('name');
            $table->string('internal_name', 96)->nullable();
            $table->unsignedTinyInteger('min_select')->default(0);
            $table->unsignedTinyInteger('max_select')->nullable()->comment('NULL means no maximum');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
        });

        Schema::create('addons', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'addon_group_id', 'addon_groups', cascade: true);
            $table->json('name');
            $table->unsignedBigInteger('price_minor')->default(0);
            $table->unsignedTinyInteger('max_quantity')->default(1);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
            $table->index(['tenant_id', 'addon_group_id', 'sort']);
        });

        Schema::create('addon_group_menu_item', function (Blueprint $table) {
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'menu_item_id', 'menu_items', cascade: true);
            TenantSchema::belongsTo($table, 'addon_group_id', 'addon_groups', cascade: true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->primary(['menu_item_id', 'addon_group_id']);
        });

        Schema::create('allergen_menu_item', function (Blueprint $table) {
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'menu_item_id', 'menu_items', cascade: true);
            $table->foreignId('allergen_id')->constrained()->restrictOnDelete();
            $table->primary(['menu_item_id', 'allergen_id']);
        });

        Schema::create('dietary_tag_menu_item', function (Blueprint $table) {
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'menu_item_id', 'menu_items', cascade: true);
            $table->foreignId('dietary_tag_id')->constrained()->restrictOnDelete();
            $table->primary(['menu_item_id', 'dietary_tag_id']);
        });

        Schema::create('branch_menu_item', function (Blueprint $table) {
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches', cascade: true);
            TenantSchema::belongsTo($table, 'menu_item_id', 'menu_items', cascade: true);
            $table->boolean('is_available')->default(true);
            $table->unsignedBigInteger('price_minor')->nullable()->comment('Branch price override');
            $table->primary(['branch_id', 'menu_item_id']);
        });

        Schema::create('menu_schedules', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'menu_category_id', 'menu_categories', nullable: true, cascade: true);
            TenantSchema::belongsTo($table, 'menu_item_id', 'menu_items', nullable: true, cascade: true);
            $table->json('weekdays')->comment('ISO weekdays, for example [1,2,3]');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamps();
        });

        Schema::create('menu_imports', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('file_path');
            $table->string('status', 16)->default('pending');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->json('errors')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
        });

        DB::statement('alter table addon_groups add constraint addon_groups_select_range check (max_select is null or max_select >= min_select)');
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_imports');
        Schema::dropIfExists('menu_schedules');
        Schema::dropIfExists('branch_menu_item');
        Schema::dropIfExists('dietary_tag_menu_item');
        Schema::dropIfExists('allergen_menu_item');
        Schema::dropIfExists('addon_group_menu_item');
        Schema::dropIfExists('addons');
        Schema::dropIfExists('addon_groups');
        Schema::dropIfExists('menu_item_variations');
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menu_categories');
        Schema::dropIfExists('taxes');
        Schema::dropIfExists('dietary_tags');
        Schema::dropIfExists('allergens');
    }
};
