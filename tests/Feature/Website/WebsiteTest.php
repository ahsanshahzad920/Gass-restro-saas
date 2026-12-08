<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\ContactMessage;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\SiteBlock;
use App\Models\SitePost;
use App\Models\SiteSubscriber;
use App\Models\Tenant;
use App\Models\TenantPage;
use App\Models\TenantSite;
use App\Support\Modules\TenantModules;
use App\Support\Settings\TenantSettings;
use App\Support\Website\ThemeRegistry;
use App\Support\Website\Website;

function websiteOn(Tenant $tenant, string $theme = 'heritage'): Tenant
{
    $tenant->run(function () use ($theme): void {
        TenantSite::query()->firstOrCreate([])->update(['is_published' => true, 'theme_key' => $theme, 'tagline' => ['en' => 'Fire and spice']]);
        $category = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true]);
        MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Suya skewer'], 'price_minor' => 1500, 'is_active' => true, 'is_featured' => true, 'spice_level' => 2, 'is_halal' => true]);
        SiteBlock::query()->create(['type' => 'hero', 'title' => ['en' => 'Hello from the grill'], 'subtitle' => ['en' => 'Charcoal every night']]);
        SiteBlock::query()->create(['type' => 'testimonial', 'title' => ['en' => 'Ada'], 'body' => ['en' => 'Best suya in town'], 'meta' => ['rating' => 5]]);
    });

    return $tenant;
}

it('shows the home page in each of the three themes, with the shared content', function (): void {
    $tenant = websiteOn(withAllModules(restaurant()));
    expect(array_keys(app(ThemeRegistry::class)->all()))->toContain('heritage', 'dessert', 'fastfood');

    foreach (['heritage', 'dessert', 'fastfood'] as $key) {
        $tenant->run(fn () => TenantSite::query()->first()?->update(['theme_key' => $key]));
        $this->get(site($tenant))->assertOk()->assertSee('ws-theme-'.$key, false)->assertSee('Suya skewer')->assertSee('"@type":["Restaurant"', false);
    }
});

it('keeps every piece of content when the theme changes', function (): void {
    $tenant = websiteOn(withAllModules(restaurant()));
    $before = $tenant->run(fn () => [SiteBlock::query()->count(), TenantSite::query()->first()?->getTranslations('tagline')]);

    $this->artisan('website:theme', ['restaurant' => $tenant->slug, 'key' => 'fastfood'])->assertSuccessful();

    expect($tenant->run(fn () => [SiteBlock::query()->count(), TenantSite::query()->first()?->getTranslations('tagline')]))->toBe($before)
        ->and($tenant->run(fn () => TenantSite::query()->value('theme_key')))->toBe('fastfood');
});

it('ignores preview_theme for guests and honours a signed staff preview link', function (): void {
    $tenant = websiteOn(withAllModules(restaurant()), 'heritage');

    $this->get(site($tenant, '?preview_theme=fastfood'))->assertOk()->assertSee('ws-theme-heritage', false)->assertDontSee('ws-theme-fastfood', false);

    $link = $tenant->run(fn () => app(Website::class)->previewLink($tenant, app(ThemeRegistry::class)->get('fastfood')));
    $this->get($link)->assertOk()->assertSee('ws-theme-fastfood', false)->assertSee('noindex', false);
});

it('serves an unpublished website (kept out of search engines) and sends visitors to /menu when the module is off', function (): void {
    $tenant = withAllModules(restaurant());

    $this->get(site($tenant))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get(site($tenant, 'reservations'))->assertOk()->assertSee('name="party_size"', false);
    $this->get(site($tenant, 'robots.txt'))->assertOk()->assertSee('Disallow: /');

    app(TenantModules::class)->toggle($tenant, 'website', false);
    $this->get(site($tenant))->assertRedirect(site($tenant, 'menu'));
    $this->get(site($tenant, 'about'))->assertRedirect(site($tenant, 'menu'));
    $this->get(site($tenant, 'reservations'))->assertOk();

    app(TenantModules::class)->toggle($tenant, 'reservations', false);
    $this->get(site($tenant, 'reservations'))->assertNotFound();
});

it('takes a reservation and a newsletter signup from the website', function (): void {
    $tenant = websiteOn(withAllModules(restaurant()));
    $branch = $tenant->run(function () {
        $branch = Branch::query()->firstOrFail();
        app(TenantSettings::class)->set('reservations.lead_minutes', 0, $branch);

        return $branch;
    });
    $when = now()->addDays(2)->setTime(19, 0);

    $this->post(site($tenant, 'site/reservations'), ['branch_id' => $branch->id, 'date' => $when->toDateString(), 'time' => '19:00', 'party_size' => 4, 'name' => 'Kofi', 'phone' => '+233200000000'])
        ->assertRedirect()->assertSessionHas('reserved');
    $this->post(site($tenant, 'site/newsletter'), ['email' => 'Guest@Example.com'])->assertSessionHas('subscribed');
    $this->post(site($tenant, 'site/newsletter'), ['email' => 'bot@example.com', 'website' => 'filled']);

    expect($tenant->run(fn () => Reservation::query()->where('name', 'Kofi')->value('party_size')))->toBe(4)
        ->and($tenant->run(fn () => SiteSubscriber::query()->pluck('email')->all()))->toBe(['guest@example.com']);
});

it('keeps posts and pages to their own restaurant', function (): void {
    $mine = websiteOn(withAllModules(restaurant()));
    $other = websiteOn(withAllModules(restaurant('second-place')));
    $other->run(function (): void {
        SitePost::query()->create(['title' => ['en' => 'Their news'], 'slug' => 'their-news', 'published_at' => now()->subDay()]);
        TenantPage::query()->create(['title' => ['en' => 'Their terms'], 'slug' => 'their-terms', 'is_published' => true]);
    });

    $this->get(site($other, 'blog/their-news'))->assertOk()->assertSee('Their news');
    $this->get(site($other, 'pages/their-terms'))->assertOk();
    $this->get(site($mine, 'blog/their-news'))->assertNotFound();
    $this->get(site($mine, 'pages/their-terms'))->assertNotFound()->assertSee('This plate is empty');
});

it('stores contact messages and lets a table call a waiter', function (): void {
    $tenant = websiteOn(withAllModules(restaurant()));
    $token = $tenant->run(fn () => DiningTable::query()->create(['branch_id' => Branch::query()->value('id'), 'name' => 'T9', 'seats' => 4])->qr_token);

    $this->get(site($tenant, 'contact'))->assertOk();
    $this->post(site($tenant, 'site/contact'), ['name' => 'Ama', 'email' => 'ama@example.com', 'message' => 'Do you cater?'])->assertSessionHas('contacted');
    $this->post(site($tenant, 'site/call-waiter'), ['table' => $token])->assertSessionHas('called');
    $this->post(site($tenant, 'site/call-waiter'), ['table' => 'nope'])->assertNotFound();

    expect($tenant->run(fn () => ContactMessage::query()->value('message')))->toBe('Do you cater?')
        ->and($tenant->run(fn () => $tenant->owner->fresh()->notifications()->count()))->toBeGreaterThanOrEqual(2);
});

it('opens every Website admin screen for the owner and hides it from another restaurant', function (): void {
    $tenant = withAllModules(restaurant());
    $other = withAllModules(restaurant('second-place'));

    moduleSmoke($tenant, $other, ['website/appearance', 'website/sections', 'website/settings', 'website/hero-slides', 'website/promo-banners', 'website/testimonials', 'website/team', 'website/gallery', 'website/posts', 'website/post-categories', 'website/pages', 'website/faq', 'website/messages', 'website/subscribers']);
});

it('serves a sitemap and robots.txt, and caches pages until the content changes', function (): void {
    $tenant = websiteOn(withAllModules(restaurant()));
    $tenant->run(fn () => SitePost::query()->create(['title' => ['en' => 'Grill night'], 'slug' => 'grill-night', 'published_at' => now()->subHour()]));

    $this->get(site($tenant, 'sitemap.xml'))->assertOk()->assertSee('blog/grill-night', false);
    $this->get(site($tenant, 'robots.txt'))->assertOk()->assertSee('Sitemap:');

    $this->get(site($tenant))->assertHeader('X-Website-Cache', 'miss');
    $this->get(site($tenant))->assertHeader('X-Website-Cache', 'hit');
    // The headline is a site setting (Website > Sections); saving it starts a new cache generation.
    $tenant->run(fn () => TenantSite::query()->first()?->update(['settings' => ['hero_headline' => 'New headline']]));
    $this->get(site($tenant))->assertHeader('X-Website-Cache', 'miss')->assertSee('New headline');
});
