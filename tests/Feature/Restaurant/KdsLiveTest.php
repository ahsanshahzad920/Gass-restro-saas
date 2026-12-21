<?php

declare(strict_types=1);

use App\Actions\Pos\RegisterSessions;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Restaurant\Pages\Kds;
use App\Filament\Restaurant\Pages\Pos;
use App\Models\Branch;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Register;
use App\Support\Settings\TenantSettings;
use Livewire\Livewire;

/*
 * The Kitchen screen is full-screen like the POS (shared layout.base, no sidebar/topbar) and must
 * render as a live Livewire component so its Start / Ready / Bump / Recall actions fire.
 */

/** @return array{0: App\Models\Tenant, 1: Branch, 2: Order} A real kitchen ticket with items. */
function kdsTicket(): array
{
    $tenant = withAllModules(restaurant());
    $owner = inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    app(TenantSettings::class)->set('pos.require_pin', false, $branch); // auth user serves; no PIN gate
    $register = Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);
    $category = MenuCategory::query()->create(['name' => ['en' => 'Mains'], 'is_active' => true]);
    $menu = Menu::query()->create(['name' => ['en' => 'All day']]);
    $menu->categories()->sync([$category->id]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof'], 'price_minor' => 2000, 'is_active' => true]);

    app(RegisterSessions::class)->open($register, 0, $owner);
    Livewire::test(Pos::class)->set('registerId', $register->id)->set('orderType', 'pickup')
        ->call('add', $dish->id)->call('add', $dish->id)->call('send')->assertHasNoErrors();

    return [$tenant, $branch, Order::query()->latest('id')->firstOrFail()];
}

it('renders the Kitchen screen full-screen as a live Livewire component (wire:id, no sidebar)', function (): void {
    $tenant = withAllModules(restaurant());

    $browser = browser();
    $browser->post(central('login'), ['email' => $tenant->owner->email, 'password' => 'password']);
    $browser->post(central('two-factor-challenge'), ['code' => otp($tenant->owner)]);

    $content = $browser->get(central('manage/'.$tenant->slug.'/kds'))->assertOk()->getContent();

    expect($content)->toContain('class="kds-root')
        ->and($content)->not->toContain('fi-sidebar'); // no panel sidebar on the full-screen page
    preg_match('/<div\b[^>]*class="kds-root\b[^>]*>/', $content, $m);
    expect($m)->not->toBeEmpty()->and($m[0])->toContain('wire:id'); // the kds-root is the Livewire root
})->group('browser');

it('KDS Start / Bump / Recall actions fire and advance the ticket', function (): void {
    [, $branch, $order] = kdsTicket();

    $c = Livewire::test(Kds::class)->set('branch', $branch->id);

    // Start all items -> items preparing, order moves off New.
    $c->call('startAll', $order->id);
    expect(OrderItem::query()->where('order_id', $order->id)->pluck('kitchen_status')->unique()->values()->all())->toBe(['preparing'])
        ->and($order->fresh()->status->value)->toBe('preparing');

    // Bump -> everything ready -> order Ready.
    $c->call('bump', $order->id);
    expect($order->fresh()->status->value)->toBe('ready');

    // Bump a Ready ticket -> Completed.
    $c->call('bump', $order->id);
    expect($order->fresh()->status->value)->toBe('completed');

    // Recall a mistaken bump -> back to Ready.
    $c->call('recall', $order->id);
    expect($order->fresh()->status->value)->toBe('ready');
});

it('a single item can be started and marked ready', function (): void {
    [, $branch, $order] = kdsTicket();
    $item = OrderItem::query()->where('order_id', $order->id)->firstOrFail();

    Livewire::test(Kds::class)->set('branch', $branch->id)
        ->call('itemStatus', $item->id, 'preparing')
        ->call('itemStatus', $item->id, 'ready');

    expect($item->fresh()->kitchen_status)->toBe('ready');
});

/** A kitchen order with one item on a given station (null = unassigned). */
function kdsOrder(Branch $branch, OrderChannel $channel, OrderStatus $status, PaymentStatus $pay, ?string $station = 'grill', bool $withItem = true): Order
{
    $order = Order::factory()->create([
        'branch_id' => $branch->id, 'channel' => $channel, 'status' => $status,
        'payment_status' => $pay, 'placed_at' => now(),
    ]);
    if ($withItem) {
        OrderItem::factory()->create(['order_id' => $order->id, 'kitchen_station' => $station, 'kitchen_status' => 'new']);
    }

    return $order->refresh();
}

it('shows an order only when kitchen-confirmed: POS now, online/QR only after accept or payment', function (): void {
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();

    $posNew = kdsOrder($branch, OrderChannel::Pos, OrderStatus::New, PaymentStatus::Pending);              // show: staff-entered
    $webPaid = kdsOrder($branch, OrderChannel::Website, OrderStatus::New, PaymentStatus::Paid);            // show: paid
    $qrAccepted = kdsOrder($branch, OrderChannel::TableQr, OrderStatus::Accepted, PaymentStatus::Pending); // show: accepted
    $webNew = kdsOrder($branch, OrderChannel::Website, OrderStatus::New, PaymentStatus::Pending);          // hide: unaccepted + unpaid
    $qrNew = kdsOrder($branch, OrderChannel::TableQr, OrderStatus::New, PaymentStatus::Pending);           // hide: unaccepted + unpaid
    $noItems = kdsOrder($branch, OrderChannel::Pos, OrderStatus::New, PaymentStatus::Pending, null, false); // hide: no items

    $ids = Livewire::test(Kds::class)->set('branch', $branch->id)->set('tab', 'active')->instance()->orders()->modelKeys();

    expect($ids)->toContain($posNew->id)->toContain($webPaid->id)->toContain($qrAccepted->id)
        ->not->toContain($webNew->id)->not->toContain($qrNew->id)->not->toContain($noItems->id);
});

it('counts always equal the rendered cards, for every tab and station', function (): void {
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();

    kdsOrder($branch, OrderChannel::Pos, OrderStatus::New, PaymentStatus::Pending, 'grill');
    kdsOrder($branch, OrderChannel::Pos, OrderStatus::Preparing, PaymentStatus::Pending, 'grill');
    kdsOrder($branch, OrderChannel::Pos, OrderStatus::Ready, PaymentStatus::Pending, 'bar');
    kdsOrder($branch, OrderChannel::Pos, OrderStatus::Completed, PaymentStatus::Paid, 'bar');
    kdsOrder($branch, OrderChannel::Website, OrderStatus::New, PaymentStatus::Paid, null);          // visible, unassigned station
    kdsOrder($branch, OrderChannel::Website, OrderStatus::New, PaymentStatus::Pending, 'grill');     // noise: unconfirmed, never counts
    kdsOrder($branch, OrderChannel::Pos, OrderStatus::New, PaymentStatus::Pending, 'grill')
        ->forceFill(['placed_at' => now()->subMinutes(20)])->save();                                 // a genuinely late ticket (>15 min)

    foreach (['', 'grill', 'bar', '__none__'] as $station) {
        foreach (['active', 'new', 'preparing', 'ready', 'delayed', 'completed'] as $tab) {
            $c = Livewire::test(Kds::class)->set('branch', $branch->id)->set('station', $station)->set('tab', $tab)->instance();
            $counts = $c->counts();
            $expected = match ($tab) {
                'active' => $counts['new'] + $counts['preparing'] + $counts['ready'],
                'delayed' => $counts['late'],
                default => $counts[$tab],
            };
            expect($c->orders()->count())->toBe($expected, "tab={$tab} station={$station}");
        }
    }
});
