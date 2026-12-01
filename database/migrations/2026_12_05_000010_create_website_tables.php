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
        // The public website: one active theme per restaurant; content is shared by every theme.
        Schema::table('tenant_sites', function (Blueprint $table) {
            $table->string('theme_key', 32)->default('masala')->after('tenant_id');
            $table->json('branding')->nullable()->after('theme')->comment('Website colours and fonts over the theme defaults');
            $table->json('settings')->nullable()->after('branding')->comment('Contact, WhatsApp, top-bar promo, maps key, analytics');
            $table->unsignedInteger('content_version')->default(1)->comment('Bumped on every change; part of the page cache key');
        });

        Schema::table('tenant_pages', function (Blueprint $table) {
            $table->json('blocks')->nullable()->after('body')->comment('Simple page builder blocks');
            $table->json('seo')->nullable()->after('blocks');
            $table->boolean('show_in_nav')->default(false)->after('is_published');
            $table->boolean('show_in_footer')->default(true)->after('show_in_nav');
        });

        // Hero slides, promo banners, testimonials, team members and FAQ: one typed table.
        Schema::create('site_blocks', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('type', 16)->comment('hero, promo, testimonial, team, faq');
            $table->json('title');
            $table->json('subtitle')->nullable();
            $table->json('body')->nullable();
            $table->json('link_label')->nullable();
            $table->string('link', 255)->nullable();
            $table->json('meta')->nullable()->comment('rating, role, badge, menu_item_id');
            $table->dateTime('ends_at')->nullable()->comment('Promo countdown');
            $table->boolean('is_visible')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'type', 'is_visible', 'sort']);
        });

        Schema::create('site_post_categories', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::referencable($table);
            $table->json('name');
            $table->string('slug', 96);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'slug']);
        });

        Schema::create('site_posts', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'site_post_category_id', 'site_post_categories', nullable: true);
            $table->json('title');
            $table->string('slug', 160);
            $table->json('excerpt')->nullable();
            $table->json('body')->nullable();
            $table->json('seo')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'slug']);
            $table->index(['tenant_id', 'published_at']);
        });

        Schema::create('site_subscribers', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('email');
            $table->string('locale', 12)->default('en');
            $table->timestamps();

            $table->unique(['tenant_id', 'email']);
        });

        Schema::table('contact_messages', function (Blueprint $table) {
            $table->string('subject', 160)->nullable()->after('phone');
        });

        // Optional extras shown on themed product cards.
        Schema::table('menu_items', function (Blueprint $table) {
            $table->boolean('is_veg')->nullable()->after('spice_level')->comment('null = not shown');
            $table->boolean('is_halal')->default(false)->after('is_veg');
            $table->unsignedTinyInteger('serves')->nullable()->after('is_halal');
            $table->string('contains_note', 160)->nullable()->after('serves')->comment('Plain text, e.g. Contains nuts and dairy');
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', fn (Blueprint $table) => $table->dropColumn(['is_veg', 'is_halal', 'serves', 'contains_note']));
        Schema::table('contact_messages', fn (Blueprint $table) => $table->dropColumn('subject'));
        Schema::dropIfExists('site_subscribers');
        Schema::dropIfExists('site_posts');
        Schema::dropIfExists('site_post_categories');
        Schema::dropIfExists('site_blocks');
        Schema::table('tenant_pages', fn (Blueprint $table) => $table->dropColumn(['blocks', 'seo', 'show_in_nav', 'show_in_footer']));
        Schema::table('tenant_sites', fn (Blueprint $table) => $table->dropColumn(['theme_key', 'branding', 'settings', 'content_version']));
    }
};
