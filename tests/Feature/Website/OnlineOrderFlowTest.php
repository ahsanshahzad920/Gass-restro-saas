<?php

declare(strict_types=1);

use App\Enums\CouponType;
use App\Enums\OrderStatus;
use App\Filament\Restaurant\Pages\Kds;
use App\Livewire\Site\CheckoutPage;
use App\Livewire\Site\OnlineOrderPage;
use App\Models\Addon;
use App\Models\AddonGroup;
use App\Models\Branch;
use App\Models\Coupon;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\MenuItemVariation;
use App\Models\OpeningHour;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

// Regression: a public $add property shadowed add(), so "$wire.add is not a function" and nothing reached the cart.
it('has no public property that shadows a callable action', function (): void {
    $props = array_map(fn (ReflectionProperty $p) => $p->getName(), (new ReflectionClass(OnlineOrderPage::class))->getProperties(ReflectionProperty::IS_PUBLIC));
    $methods = array_map(fn (ReflectionMethod $m) => $m->getName(), (new ReflectionClass(OnlineOrderPage::class))->getMethods(ReflectionMethod::IS_PUBLIC));

    expect(array_intersect($props, $methods))->toBe([]);
});

it('orders online: add, options sheet, quantity, voucher, place, confirmation, back office and KDS', function (): void {
    $tenant = withAllModules(restaurant());
    $owner = inPanel($tenant);

    $category = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true]);
    Menu::query()->create(['name' => ['en' => 'All day'], 'is_active' => true])->categories()->sync([$category->id]);
    $plain = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof rice'], 'price_minor' => 1000, 'is_active' => true]);
    $suya = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Suya'], 'price_minor' => 1500, 'is_active' => true]);
    $large = MenuItemVariation::query()->create(['menu_item_id' => $suya->id, 'name' => ['en' => 'Large'], 'price_minor' => 2000, 'is_active' => true, 'is_default' => true]);
    $group = AddonGroup::query()->create(['name' => ['en' => 'Extras'], 'min_select' => 0, 'max_select' => 2]);
    $pepper = Addon::query()->create(['addon_group_id' => $group->id, 'name' => ['en' => 'Pepper'], 'price_minor' => 200, 'is_active' => true]);
    $suya->addonGroups()->sync([$group->id]);
    Coupon::query()->create(['kind' => 'voucher', 'code' => 'TEN', 'name' => 'Ten', 'type' => CouponType::Percentage, 'percent' => 10, 'is_active' => true]);

    $page = Livewire::test(OnlineOrderPage::class)
        ->call('add', $plain->id)
        ->assertSet('cart.0.item', $plain->id)
        ->call('changeQuantity', 0, 1)->assertSet('cart.0.quantity', 2)
        ->call('changeQuantity', 0, -1)->assertSet('cart.0.quantity', 1)
        ->call('add', $suya->id)
        ->assertSet('editingItem', $suya->id)
        ->assertSet('editingVariation', $large->id)
        ->set('editingAddons', [$pepper->id => true])
        ->call('confirmItem')
        ->assertSet('cart.1.unit', 2200);

    // Checkout is its own page now: details, voucher, place → the live tracker.
    Livewire::test(CheckoutPage::class)
        ->set('cart', $page->get('cart'))
        ->call('place')->assertHasErrors(['name', 'phone'])
        ->set('code', 'TEN')
        ->set('name', 'Ada')
        ->set('phone', '+1 555 0100')
        ->call('place')
        ->assertHasNoErrors()
        ->assertSet('cart', []);

    $order = Order::query()->with('items')->latest('id')->firstOrFail();
    tenancy()->end();
    $this->get(site($tenant, 'order/'.$order->reference))->assertOk()->assertSee(__('Thank you! We have your order'));
    expect($order->items)->toHaveCount(2)
        ->and($order->customer_name)->toBe('Ada')
        ->and($order->status)->toBe(OrderStatus::New)
        ->and((int) $order->discount_minor)->toBeGreaterThan(0);

    $this->actingAs($owner)->get(central("manage/{$tenant->slug}/orders"))->assertOk()->assertSee((string) $order->daily_number);
    tenancy()->initialize($tenant);
    // A pay-at-counter website order waits in the POS "Incoming" queue (New + unpaid is not yet
    // kitchen-confirmed); once it is accepted it reaches the kitchen board.
    expect(Livewire::test(Kds::class)->instance()->orders()->pluck('id')->all())->not->toContain($order->id);
    app(\App\Actions\Orders\ChangeOrderStatus::class)->handle($order, OrderStatus::Accepted, $owner);
    expect(Livewire::test(Kds::class)->instance()->orders()->pluck('id')->all())->toContain($order->id);
});

it('opens the item sheet from ?add= (and /item/{slug}) on arrival', function (): void {
    tenancy()->initialize(withAllModules(restaurant()));
    $category = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true]);
    Menu::query()->create(['name' => ['en' => 'All day'], 'is_active' => true])->categories()->sync([$category->id]);
    $item = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof rice'], 'price_minor' => 1000, 'is_active' => true]);

    // ?add= (and /item/{slug}) opens the dish's sheet.
    Livewire::withQueryParams(['add' => $item->id])->test(OnlineOrderPage::class)->assertSet('editingItem', $item->id);
});

it('offers later-today pickup times inside opening hours and saves the chosen one', function (): void {
    $tenant = withAllModules(restaurant());
    tenancy()->initialize($tenant);
    $branch = Branch::query()->where('is_default', true)->firstOrFail();
    $branch->forceFill(['timezone' => 'Australia/Melbourne'])->save();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 12:02', 'Australia/Melbourne'));
    $category = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Suya'], 'price_minor' => 1500, 'is_active' => true]);
    $line = ['item' => $dish->id, 'name' => 'Suya', 'variation' => null, 'addons' => [], 'quantity' => 1, 'unit' => 1500, 'note' => ''];

    // No opening hours: only "As soon as possible".
    expect(Livewire::test(CheckoutPage::class)->instance()->slots())->toBeEmpty();

    OpeningHour::query()->create(['branch_id' => $branch->id, 'weekday' => 2, 'opens_at' => '11:00', 'closes_at' => '15:00']);
    $slots = Livewire::test(CheckoutPage::class)->instance()->slots();
    expect($slots->keys()->first())->toBe('2026-12-08 12:30')->and($slots->keys()->last())->toBe('2026-12-08 14:45');

    Livewire::test(CheckoutPage::class)->set('cart', [$line])->set('name', 'Ada')->set('phone', '+61 400 000 000')
        ->set('when', '2026-12-08 23:00')->call('place')->assertHasErrors(['when'])
        ->set('when', '2026-12-08 13:15')->call('place')->assertHasNoErrors();
    expect(Order::query()->latest('id')->firstOrFail()->scheduled_for?->setTimezone('Australia/Melbourne')->format('H:i'))->toBe('13:15');
    CarbonImmutable::setTestNow();
});

it('when closed, still lets the customer build a basket to order for a later slot', function (): void {
    $tenant = withAllModules(restaurant());
    tenancy()->initialize($tenant);
    Branch::query()->update(['timezone' => 'America/New_York']);
    // 4 am Tuesday, open 12 pm – 2 am: closed now, but there is a later slot to order for.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 04:00', 'America/New_York'));
    $category = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true]);
    $menu = Menu::query()->create(['name' => ['en' => 'All day'], 'is_active' => true, 'is_online' => true]);
    $menu->categories()->sync([$category->id]);
    $menu->hours()->create(['weekdays' => [1, 2, 3, 4, 5, 6, 7], 'starts_at' => '12:00', 'ends_at' => '02:00']);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Suya'], 'price_minor' => 1500, 'is_active' => true]);

    $page = Livewire::test(OnlineOrderPage::class);
    expect($page->instance()->orderingOpen())->toBeFalse()
        ->and($page->instance()->canSchedule())->toBeTrue()
        ->and($page->instance()->canOrder())->toBeTrue();

    // Adding no longer aborts with 422 while closed: the basket fills and the slot is chosen at checkout.
    $page->call('add', $dish->id)->assertHasNoErrors()->assertSet('cart.0.item', $dish->id);
    CarbonImmutable::setTestNow();
});

it('when closed, offers the next opening times from the menu hours and blocks "as soon as possible"', function (): void {
    $tenant = withAllModules(restaurant());
    tenancy()->initialize($tenant);
    Branch::query()->update(['timezone' => 'America/New_York']);
    // 4 am on Tuesday in New York; the only hours are the online menu's, 12 pm – 2 am every day.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 04:00', 'America/New_York'));
    $category = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true]);
    $menu = Menu::query()->create(['name' => ['en' => 'All day'], 'is_active' => true, 'is_online' => true]);
    $menu->categories()->sync([$category->id]);
    $menu->hours()->create(['weekdays' => [1, 2, 3, 4, 5, 6, 7], 'starts_at' => '12:00', 'ends_at' => '02:00']);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Suya'], 'price_minor' => 1500, 'is_active' => true]);
    $line = ['item' => $dish->id, 'name' => 'Suya', 'variation' => null, 'addons' => [], 'quantity' => 1, 'unit' => 1500, 'note' => ''];

    $page = Livewire::test(CheckoutPage::class)->set('cart', [$line]);
    expect($page->instance()->openNow())->toBeFalse()
        ->and($page->instance()->slots()->keys()->first())->toBe('2026-12-08 12:20') // opens 12:00 + 20 min preparation
        ->and($page->get('when'))->toBe('2026-12-08 12:20');
    $page->assertSee(__('Closed now — order for later'))->assertDontSee(__('As soon as possible (~:n min)', ['n' => 20]));

    $page->set('name', 'Ada')->set('phone', '+1 212 555 0100')->set('when', 'asap')->call('place')->assertHasErrors(['when']);
    CarbonImmutable::setTestNow();
});
