<?php

declare(strict_types=1);

use App\Enums\SubscriptionStatus;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;

it('serves the restaurant sitemap and a robots.txt with a Sitemap line, even before publishing', function (): void {
    $tenant = withAllModules(restaurant());
    tenancy()->initialize($tenant);
    $cat = MenuCategory::query()->create(['name' => ['en' => 'Small plates'], 'slug' => 'small-plates', 'is_active' => true]);
    $item = MenuItem::query()->create(['menu_category_id' => $cat->id, 'name' => ['en' => 'Suya'], 'slug' => 'suya', 'price_minor' => 1500, 'is_active' => true]);
    Menu::query()->create(['name' => ['en' => 'All day'], 'is_active' => true])->categories()->sync([$cat->id]);
    tenancy()->end();

    $this->get(site($tenant, 'sitemap.xml'))->assertOk()->assertSee(site($tenant, 'menu/small-plates'), false)->assertDontSee('/item/', false);
    $this->get(site($tenant, 'robots.txt'))->assertOk()->assertSee('Sitemap: '.site($tenant, 'sitemap.xml'), false);
    $this->get(site($tenant, 'item/suya'))->assertHeader('X-Robots-Tag', 'noindex');
});

it('gives each menu page its own title, description and self-referencing canonical', function (): void {
    $tenant = withAllModules(restaurant());
    tenancy()->initialize($tenant);
    $cat = MenuCategory::query()->create(['name' => ['en' => 'Small plates'], 'slug' => 'small-plates', 'is_active' => true]);
    MenuItem::query()->create(['menu_category_id' => $cat->id, 'name' => ['en' => 'Suya'], 'price_minor' => 1500, 'is_active' => true]);
    Menu::query()->create(['name' => ['en' => 'All day'], 'is_active' => true])->categories()->sync([$cat->id]);
    tenancy()->end();

    $this->get(site($tenant, 'menu/small-plates?table=x'))->assertOk()
        ->assertSee('<title>Small plates | '.$tenant->name.' menu</title>', false)
        ->assertSee('<link rel="canonical" href="'.site($tenant, 'menu/small-plates').'">', false)
        ->assertSee('<meta name="description" content="Small plates at '.$tenant->name, false);
    $this->get(site($tenant, 'menu'))->assertSee('<title>Menu | '.$tenant->name.'</title>', false)
        ->assertSee('<link rel="canonical" href="'.site($tenant, 'menu').'">', false);
    $this->get(site($tenant))->assertSee('<meta name="description" content="', false);
});

it('serves the platform sitemap, robots.txt and llms.txt', function (): void {
    $this->get(central('sitemap.xml'))->assertOk()->assertSee('<urlset', false)->assertSee(central('privacy'), false);
    $this->get(central('robots.txt'))->assertOk()->assertSee('Sitemap: '.central('sitemap.xml'), false)->assertSee('Disallow: /admin');
    $this->get(central('llms.txt'))->assertOk()->assertSee('## Plans')->assertSee(central('privacy'), false);
});

it('links platform pages, sections and sign-in with clean URLs', function (): void {
    $this->get(central('log-in'))->assertStatus(301)->assertRedirect(central('login'));

    $this->get(central('privacy'))->assertOk()
        ->assertSee('href="'.central('#features').'"', false)
        ->assertSee('href="'.central('about').'"', false)
        ->assertDontSee('/p/about', false)
        ->assertDontSee('log-in', false);
    $this->get(central())->assertSee('href="#features"', false);
});

it('hides the upgrade promo when the plan already has every module', function (): void {
    $tenant = restaurant();
    $price = PlanPrice::factory()->for(Plan::factory()->state(['features' => ['*' => true], 'type' => 'complimentary']))->create();
    $tenant->run(fn () => Subscription::factory()->create(['plan_price_id' => $price->id, 'status' => SubscriptionStatus::Active]));

    $this->actingAs($tenant->owner)->get(central("manage/{$tenant->slug}/website/appearance"))->assertOk()->assertDontSee(__('Unlock more tools — upgrade your plan'));
});
