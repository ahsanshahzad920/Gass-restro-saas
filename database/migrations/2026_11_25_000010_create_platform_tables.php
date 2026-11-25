<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->char('code', 3)->primary();
            $table->string('name', 64);
            $table->string('symbol', 8);
            $table->unsignedTinyInteger('decimals')->default(2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('languages', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();
            $table->string('name', 64);
            $table->string('native_name', 64);
            $table->string('direction', 3)->default('ltr');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        // Overrides edited in the admin UI. Shipped defaults stay in lang/*.json.
        Schema::create('translation_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('language_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->text('value');
            $table->timestamps();

            $table->unique(['language_id', 'key']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 64);
            $table->string('key', 96);
            $table->longText('value')->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->timestamps();

            $table->unique(['group', 'key']);
        });

        Schema::create('templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique()->comment('Matches resources/views/templates/{key}');
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('category', 32);
            $table->string('version', 16)->default('1.0.0');
            $table->json('config')->comment('Default tokens, sections and fonts');
            $table->boolean('is_enabled')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['is_enabled', 'category', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('templates');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('translation_overrides');
        Schema::dropIfExists('languages');
        Schema::dropIfExists('currencies');
    }
};
