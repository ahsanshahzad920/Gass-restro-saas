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
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('name', 32);
            $table->string('symbol', 12);
            $table->unsignedBigInteger('base_unit_id')->nullable()->comment('NULL for a base unit such as g or ml');
            $table->decimal('factor', 18, 6)->default(1)->comment('How many base units one of this is: kg = 1000 g');
            $table->timestamps();

            TenantSchema::referencable($table);
        });

        Schema::create('ingredients', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('name', 96);
            TenantSchema::belongsTo($table, 'unit_id', 'units');
            $table->unsignedBigInteger('cost_minor')->default(0)->comment('Per one unit, last purchase price');
            $table->decimal('reorder_level', 14, 3)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
        });

        Schema::create('stock_levels', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'ingredient_id', 'ingredients', cascade: true);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->decimal('quantity', 14, 3)->default(0);
            $table->dateTime('alerted_at')->nullable()->comment('Low-stock alert sent; cleared when stock goes back up');
            $table->timestamps();

            $table->unique(['ingredient_id', 'branch_id']);
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('name', 120);
            $table->string('contact_name', 96)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'supplier_id', 'suppliers');
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('reference', 32)->nullable();
            $table->string('status', 16)->default('draft')->comment('draft, ordered, received, cancelled');
            $table->date('expected_on')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->unsignedBigInteger('total_minor')->default(0);
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            TenantSchema::referencable($table);
        });

        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'purchase_id', 'purchases', cascade: true);
            TenantSchema::belongsTo($table, 'ingredient_id', 'ingredients');
            $table->decimal('quantity', 14, 3);
            $table->unsignedBigInteger('unit_cost_minor');
            $table->timestamps();
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'from_branch_id', 'branches');
            TenantSchema::belongsTo($table, 'to_branch_id', 'branches');
            $table->string('status', 16)->default('draft')->comment('draft, sent, received, cancelled');
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            TenantSchema::referencable($table);
        });

        Schema::create('stock_transfer_lines', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'stock_transfer_id', 'stock_transfers', cascade: true);
            TenantSchema::belongsTo($table, 'ingredient_id', 'ingredients');
            $table->decimal('quantity', 14, 3);
            $table->timestamps();
        });

        Schema::create('recipe_lines', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->unsignedBigInteger('menu_item_id')->nullable();
            $table->unsignedBigInteger('addon_id')->nullable();
            TenantSchema::belongsTo($table, 'ingredient_id', 'ingredients');
            $table->decimal('quantity', 12, 4)->comment('In the ingredient unit, per one product or option');
            $table->decimal('loss_percent', 5, 2)->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'menu_item_id']);
            $table->index(['tenant_id', 'addon_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'ingredient_id', 'ingredients');
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('type', 20)->comment('purchase, sale, sale_reversal, waste, adjustment, count, transfer_in, transfer_out');
            $table->decimal('quantity', 14, 3)->comment('Positive adds stock, negative removes it');
            $table->decimal('balance_after', 14, 3);
            $table->unsignedBigInteger('unit_cost_minor')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('purchase_id')->nullable();
            $table->unsignedBigInteger('stock_transfer_id')->nullable();
            $table->unsignedBigInteger('reason_id')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();

            // An order deducts each ingredient once, and is reversed at most once.
            $table->unique(['tenant_id', 'order_id', 'ingredient_id', 'type']);
            $table->index(['tenant_id', 'branch_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['stock_movements', 'recipe_lines', 'stock_transfer_lines', 'stock_transfers', 'purchase_lines', 'purchases', 'suppliers', 'stock_levels', 'ingredients', 'units'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
