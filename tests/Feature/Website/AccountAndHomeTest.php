<?php

declare(strict_types=1);

use App\Actions\Orders\PlaceOrder;
use App\Enums\OrderChannel;
use App\Enums\OrderType;
use App\Enums\ReservationStatus;
use App\Livewire\Site\OnlineOrderPage;
use App\Models\Addon;
use App\Models\AddonGroup;
use App\Models\Branch;
use App\Models\CustomerAddress;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Support\Website\SiteCart;
use App\Support\Website\Website;
use Livewire\Livewire;

it('uses the restaurant\'s name and cuisine, never theme demo text, for the home copy', function (): void {
    $tenant = withAllModules(restaurant('baobab-table'));
    tenancy()->initialize($tenant);
    $website = app(Website::class);

    expect($website->copy('hero_headline'))->toContain('Baobab Table')->not->toContain('Desi')
        ->and($website->copy('about_title'))->toBe(__('The story of :name', ['name' => 'Baobab Table']));
});

it('lets a guest reorder, cancel a booking and save an address from the account page', function (): void {
    $tenant = withAllModules(restaurant());
    $customer = customerOf($tenant);
    tenancy()->initialize($tenant);
    $customer->forceFill(['email_verified_at' => now()])->save();
    $category = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Suya'], 'price_minor' => 1500, 'is_active' => true]);
    $order = app(PlaceOrder::class)->handle(Branch::query()->firstOrFail(), OrderType::Pickup, OrderChannel::Website,
        [['menu_item_id' => $dish->id, 'quantity' => 2]], ['customer_id' => $customer->id, 'customer_name' => 'Ada']);
    $booking = Reservation::query()->create(['branch_id' => Branch::query()->value('id'), 'customer_id' => $customer->id, 'status' => ReservationStatus::Confirmed,
        'name' => 'Ada', 'phone' => '0400', 'party_size' => 2, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHours(2)]);

    $this->actingAs($customer->refresh(), 'customer');
    $this->get(site($tenant, 'account'))->assertOk()->assertSee(__('Reorder'))->assertSee(__('Saved addresses'));
    $this->post(site($tenant, 'account/orders/'.$order->reference.'/reorder'))->assertRedirect();
    expect(app(SiteCart::class)->lines()[0]['quantity'] ?? null)->toBe(2);

    $this->post(site($tenant, 'account/reservations/'.$booking->id.'/cancel'))->assertRedirect();
    expect($tenant->run(fn () => $booking->refresh()->status))->toBe(ReservationStatus::Canceled);

    $this->post(site($tenant, 'account/addresses'), ['line1' => '10 Brunswick St', 'city' => 'Fitzroy', 'postal_code' => '3065'])->assertRedirect();
    expect($tenant->run(fn () => CustomerAddress::query()->where('customer_id', $customer->id)->first()?->is_default))->toBeTrue();
});

it('edits a cart line in the item sheet and replaces it', function (): void {
    $tenant = withAllModules(restaurant());
    tenancy()->initialize($tenant);
    $category = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true]);
    Menu::query()->create(['name' => ['en' => 'All day'], 'is_active' => true])->categories()->sync([$category->id]);
    $suya = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Suya'], 'price_minor' => 1500, 'is_active' => true]);
    $group = AddonGroup::query()->create(['name' => ['en' => 'Extras'], 'min_select' => 0, 'max_select' => 2]);
    $pepper = Addon::query()->create(['addon_group_id' => $group->id, 'name' => ['en' => 'Pepper'], 'price_minor' => 200, 'is_active' => true]);
    $suya->addonGroups()->sync([$group->id]);

    Livewire::test(OnlineOrderPage::class)
        ->call('open', $suya->id)->call('confirmItem')->assertCount('cart', 1)
        ->call('editLine', 0)->assertSet('editingItem', $suya->id)->assertSet('editingLine', 0)
        ->set('editingAddons', [$pepper->id => true])->set('editingQty', 3)->call('confirmItem')
        ->assertCount('cart', 1)->assertSet('cart.0.quantity', 3)->assertSet('cart.0.unit', 1700);
});

it('serves llms.txt and puts Restaurant JSON-LD on every page, the full Menu on /menu', function (): void {
    $tenant = withAllModules(restaurant());
    $tenant->run(function (): void {
        $category = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true, 'slug' => 'grill']);
        Menu::query()->create(['name' => ['en' => 'All day'], 'is_active' => true])->categories()->sync([$category->id]);
        MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Suya'], 'price_minor' => 1500, 'is_active' => true]);
    });

    $this->get(site($tenant, 'llms.txt'))->assertOk()->assertSee('# Saffron Table', false)->assertSee('Suya');
    $this->get(site($tenant, 'about'))->assertOk()->assertSee('"LocalBusiness"', false)->assertDontSee('"hasMenuSection"', false);
    $this->get(site($tenant, 'menu'))->assertOk()->assertSee('"hasMenuSection"', false);
});

it('lets search engines crawl the restaurant site except private pages, with the sitemap line', function (): void {
    $tenant = withAllModules(restaurant());

    $this->get(site($tenant, 'robots.txt'))->assertOk()
        ->assertDontSee("Disallow: /\n", false)
        ->assertSee("Disallow: /account\nDisallow: /checkout\nDisallow: /order/\nDisallow: /login\nDisallow: /register\nDisallow: /cart\n", false)
        ->assertSee('Sitemap: ', false);
});

it('gives every page a preview image and its own description, and fills JSON-LD from the branch', function (): void {
    $tenant = withAllModules(restaurant());
    $tenant->run(function (): void {
        Branch::query()->where('is_default', true)->update(['address_line1' => '1 Smith St', 'city' => 'Fitzroy', 'region' => 'VIC', 'postal_code' => '3065',
            'phone' => '+61 3 9000 0000', 'latitude' => -37.8, 'longitude' => 144.98]);
        \App\Models\OpeningHour::query()->create(['branch_id' => Branch::query()->value('id'), 'weekday' => 1, 'opens_at' => '11:00', 'closes_at' => '22:00']);
    });

    $descriptions = [];
    foreach (['about', 'contact', 'blog', 'reservations'] as $page) {
        $html = $this->get(site($tenant, $page))->assertOk()->assertSee('property="og:image"', false)->getContent();
        preg_match('/name="description" content="([^"]*)"/', (string) $html, $m);
        $descriptions[] = $m[1] ?? '';
    }
    expect(array_unique($descriptions))->toHaveCount(4);

    $this->get(site($tenant, 'about'))->assertSee('"streetAddress":"1 Smith St"', false)->assertSee('"telephone":"+61 3 9000 0000"', false)
        ->assertSee('"GeoCoordinates"', false)->assertSee('"OpeningHoursSpecification"', false)->assertSee('"image":', false);
    $this->get(central())->assertSee('name="description"', false)->assertSee('property="og:image"', false);
});

it('keeps an unpublished site open but noindex on every page, menu included', function (): void {
    $tenant = withAllModules(restaurant());
    $tenant->run(fn () => \App\Models\TenantSite::query()->update(['is_published' => false]));

    foreach (['', 'about', 'menu', 'reservations'] as $page) {
        $this->get(site($tenant, $page))->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
    }
    $tenant->run(fn () => \App\Models\TenantSite::query()->update(['is_published' => true]));
    $this->get(site($tenant, 'menu'))->assertOk()->assertDontSee('<meta name="robots" content="noindex">', false);
});
