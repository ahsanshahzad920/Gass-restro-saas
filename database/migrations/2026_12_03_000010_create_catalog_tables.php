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
        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->json('name');
            $table->json('description')->nullable();
            $table->boolean('is_online')->default(true)->comment('Shown on the website and table QR menu');
            $table->boolean('is_pos')->default(true)->comment('Shown on the POS');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
        });

        Schema::create('branch_menu', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'menu_id', 'menus', cascade: true);
            TenantSchema::belongsTo($table, 'branch_id', 'branches', cascade: true);
            $table->unique(['menu_id', 'branch_id']);
        });

        Schema::create('menu_category_menu', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'menu_id', 'menus', cascade: true);
            TenantSchema::belongsTo($table, 'menu_category_id', 'menu_categories', cascade: true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->unique(['menu_id', 'menu_category_id']);
        });

        Schema::create('menu_hours', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'menu_id', 'menus', cascade: true);
            $table->json('weekdays')->comment('ISO days 1 (Monday) to 7');
            $table->time('starts_at');
            $table->time('ends_at')->comment('Earlier than starts_at means past midnight');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_hours');
        Schema::dropIfExists('menu_category_menu');
        Schema::dropIfExists('branch_menu');
        Schema::dropIfExists('menus');
    }
};
