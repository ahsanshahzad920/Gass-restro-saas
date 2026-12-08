<?php

declare(strict_types=1);

use App\Enums\PublishStatus;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\OnlineMenu;
use App\Models\Page;
use App\Models\TenantSite;

function menuFixture(): array
{
    $grill = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'slug' => 'grill', 'is_active' => true]);
    $drinks = MenuCategory::query()->create(['name' => ['en' => 'Drinks'], 'slug' => 'drinks', 'is_active' => true]);
    $menu = Menu::query()->create(['name' => ['en' => 'All day'], 'is_active' => true]);
    $menu->categories()->sync([$grill->id, $drinks->id]);
    OnlineMenu::query()->create(['menu_id' => $menu->id, 'name' => 'All day', 'slug' => 'all-day', 'is_active' => true, 'is_default' => true]);
    OnlineMenu::query()->create(['menu_id' => $menu->id, 'name' => 'Late night', 'slug' => 'late-night', 'is_active' => true, 'is_default' => false]);
    $item = MenuItem::query()->create(['menu_category_id' => $grill->id, 'name' => ['en' => 'Suya'], 'slug' => 'suya', 'price_minor' => 1500, 'is_active' => true]);
    // A second category with a dish, so the menu shows category chips.
    MenuItem::query()->create(['menu_category_id' => $drinks->id, 'name' => ['en' => 'Zobo'], 'slug' => 'zobo', 'price_minor' => 400, 'is_active' => true]);

    return [$grill, $item];
}

it('serves the restaurant menu at /menu and /menu/{category}, and 301s every old menu link', function (): void {
    $tenant = withAllModules(restaurant());
    tenancy()->initialize($tenant);
    [$grill, $item] = menuFixture();
    $table = DiningTable::factory()->create(['branch_id' => Branch::query()->value('id')]);
    tenancy()->end();

    $this->get(site($tenant, 'menu'))->assertOk()->assertSee('Suya')->assertSee('href="'.site($tenant, 'menu/grill').'"', false);
    $this->get(site($tenant, 'menu/grill'))->assertOk()->assertSee('Suya');
    // The whole menu, scrolled to Drinks by the category bar.
    $this->get(site($tenant, 'menu/drinks'))->assertOk()->assertSee('Suya')->assertSee('Zobo');
    $this->get(site($tenant, 'menu/nothing-here'))->assertNotFound();

    $this->get(site($tenant, 'order'))->assertStatus(301)->assertRedirect(site($tenant, 'menu'));
    $this->get(site($tenant, 'order?table='.$table->qr_token))->assertStatus(301)->assertRedirect(site($tenant, 'menu?table='.$table->qr_token));
    $this->get(site($tenant, 'order?cat='.$grill->id))->assertStatus(301)->assertRedirect(site($tenant, 'menu/grill'));
    $this->get(site($tenant, 'menu?cat='.$grill->id))->assertStatus(301)->assertRedirect(site($tenant, 'menu/grill'));
    $this->get(site($tenant, 'menu/all-day'))->assertStatus(301)->assertRedirect(site($tenant, 'menu'));
    $this->get(site($tenant, 'menu/late-night'))->assertStatus(301)->assertRedirect(site($tenant, 'menu?menu=late-night'));

    $this->get(site($tenant, 'item/suya'))->assertRedirect(site($tenant, 'menu?add='.$item->id));
    $this->get(site($tenant, 'cart'))->assertRedirect(site($tenant, 'menu').'#cart');
    $this->get(site($tenant, 'checkout'))->assertOk(); // checkout is its own page now
    // Printed table QR codes keep working.
    $this->get(site($tenant, 't/'.$table->qr_token))->assertRedirect(site($tenant, 'menu?table='.$table->qr_token));
});

it('lists menu categories in the restaurant sitemap', function (): void {
    $tenant = withAllModules(restaurant());
    tenancy()->initialize($tenant);
    menuFixture();
    TenantSite::query()->firstOrCreate([])->update(['is_published' => true]);
    tenancy()->end();

    $this->get(site($tenant, 'sitemap.xml'))->assertOk()->assertSee(site($tenant, 'menu'), false)->assertSee(site($tenant, 'menu/grill'), false);
});

it('serves platform pages at the top level and 301s /p/{slug}', function (): void {
    Page::query()->updateOrCreate(['slug' => 'privacy'], ['title' => ['en' => 'Privacy'], 'body' => ['en' => 'Hi'], 'status' => PublishStatus::Published]);

    $this->get(central('privacy'))->assertOk()->assertSee('<link rel="canonical" href="'.central('privacy').'">', false);
    $this->get(central('p/privacy'))->assertStatus(301)->assertRedirect(central('privacy'));
    foreach (['features', 'templates', 'pricing'] as $section) {
        $this->get(central($section))->assertStatus(301)->assertRedirect(central('#'.$section));
    }
    $this->get(central())->assertSee('href="'.central('privacy').'"', false);
});

it('keeps the back office under /manage and 301s the old /dashboard/{restaurant} links', function (): void {
    $tenant = withAllModules(restaurant());

    $this->actingAs($tenant->owner)->get(central("dashboard/{$tenant->slug}"))->assertStatus(301)->assertRedirect(central("manage/{$tenant->slug}/welcome"));
    $this->actingAs($tenant->owner)->get(central("dashboard/{$tenant->slug}/domains"))->assertStatus(301)->assertRedirect(central("manage/{$tenant->slug}/domains"));
    $this->actingAs($tenant->owner)->get(central("dashboard/{$tenant->slug}/staff"))->assertStatus(301)->assertRedirect(central("manage/{$tenant->slug}/staff"));
    $this->actingAs($tenant->owner)->get(central("manage/{$tenant->slug}/domains"))->assertOk();
    $this->actingAs($tenant->owner)->get(central("manage/{$tenant->slug}/welcome"))->assertRedirect();
});
