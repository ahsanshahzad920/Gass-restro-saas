<?php

declare(strict_types=1);

use App\Actions\Orders\TakePayment;
use App\Actions\Pos\RegisterSessions;
use App\Enums\OrderStatus;
use App\Filament\Restaurant\Pages\Pos;
use App\Models\Addon;
use App\Models\AddonGroup;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Enums\PaymentStatus;
use App\Models\OrderPayment;
use App\Models\Register;
use App\Support\Settings\TenantSettings;
use Livewire\Livewire;

/**
 * A fresh tenant with an open register and a simple menu. Returns the pieces the tests drive.
 *
 * @return array{owner: \App\Models\User, branch: Branch, register: Register, dish: MenuItem}
 */
function posFixture(bool $requirePin = false): array
{
    $tenant = withAllModules(restaurant());
    $owner = inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    app(TenantSettings::class)->set('pos.require_pin', $requirePin, $branch);
    $register = Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);

    $category = MenuCategory::query()->create(['name' => ['en' => 'Mains'], 'is_active' => true]);
    $menu = Menu::query()->create(['name' => ['en' => 'All day']]);
    $menu->categories()->sync([$category->id]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof'], 'price_minor' => 2000, 'is_active' => true]);

    return compact('owner', 'branch', 'register', 'dish');
}

// ---- Characterization: lock the current POS behaviour before the rebuild ----

it('POS cart: identical lines merge, qty steps, and remove clears', function (): void {
    ['dish' => $dish] = posFixture();

    Livewire::test(Pos::class)
        ->set('orderType', 'pickup')
        ->call('add', $dish->id)->call('add', $dish->id)
        ->assertSet('cart.0.quantity', 2)
        ->call('quantity', 0, 1)->assertSet('cart.0.quantity', 3)
        ->call('quantity', 0, -1)->assertSet('cart.0.quantity', 2)
        ->call('remove', 0)->assertSet('cart', []);
});

it('POS options: confirmItem enforces min/max and adds the add-on price', function (): void {
    ['dish' => $dish] = posFixture();
    $group = AddonGroup::query()->create(['name' => ['en' => 'Size'], 'min_select' => 1, 'max_select' => 1]);
    $large = Addon::query()->create(['addon_group_id' => $group->id, 'name' => ['en' => 'Large'], 'price_minor' => 500]);
    $dish->addonGroups()->attach($group->id);

    Livewire::test(Pos::class)
        ->set('orderType', 'pickup')
        ->call('add', $dish->id)
        ->assertSet('editingItem', $dish->id)   // opens the modal, nothing added yet
        ->assertSet('cart', [])
        ->call('confirmItem')->assertHasErrors('editingAddons')   // required group not chosen
        ->set('editingAddons', ['g'.$group->id => $large->id])
        ->call('confirmItem')
        ->assertSet('cart.0.unit', 2500);        // 2000 + 500 add-on
});

it('POS hold/resume parks and restores the basket', function (): void {
    ['dish' => $dish] = posFixture();

    $c = Livewire::test(Pos::class)
        ->set('orderType', 'pickup')
        ->call('add', $dish->id)
        ->call('hold')
        ->assertSet('cart', []);

    expect($c->instance()->held())->toHaveCount(1);
    $id = array_key_first($c->instance()->held());
    $c->call('resume', $id)->assertSet('cart.0.item', $dish->id);
});

it('POS requires a PIN sign-in before taking payment when the setting is on', function (): void {
    ['dish' => $dish, 'register' => $register] = posFixture(requirePin: true);

    Livewire::test(Pos::class)
        ->set('registerId', $register->id)
        ->set('orderType', 'pickup')
        ->call('add', $dish->id)
        ->call('pay')
        ->assertHasErrors('pin');
});

it('POS cash movement records in and out against the open session', function (): void {
    ['owner' => $owner, 'register' => $register] = posFixture();
    app(RegisterSessions::class)->open($register, 10000, $owner);

    Livewire::test(Pos::class)
        ->set('registerId', $register->id)
        ->set('cashType', 'in')->set('cashAmount', '5.00')->call('moveCash')
        ->set('cashType', 'out')->set('cashAmount', '3.00')->call('moveCash');

    expect((int) CashMovement::query()->where('type', 'in')->sum('amount_minor'))->toBe(500)
        ->and((int) CashMovement::query()->where('type', 'out')->sum('amount_minor'))->toBe(300);
});

// ---- Additions: money balances to the cent, and payments are idempotent ----

it('register session balances open -> sale -> cash moves -> close to the cent', function (): void {
    ['owner' => $owner, 'branch' => $branch, 'register' => $register] = posFixture();
    $session = app(RegisterSessions::class)->open($register, 10000, $owner); // $100.00 float

    $order = Order::factory()->create(['branch_id' => $branch->id, 'pos_session_id' => $session->id, 'subtotal_minor' => 2000, 'total_minor' => 2000, 'status' => OrderStatus::New]);
    app(TakePayment::class)->pay($order, 'cash', 2000, 2000, by: $owner);

    app(RegisterSessions::class)->move($session, 'in', 500, null, null, $owner);
    app(RegisterSessions::class)->move($session, 'out', 300, null, null, $owner);

    $report = app(RegisterSessions::class)->report($session);
    // 10000 float + 2000 cash sale - 0 refunds + 500 in - 300 out
    expect($report['expected'])->toBe(12200)
        ->and($report['cash_sales'])->toBe(2000);

    $closed = app(RegisterSessions::class)->close($session, 12200, $owner);
    expect($closed->variance_minor)->toBe(0);

    $short = app(RegisterSessions::class);
    $session2 = $short->open(Register::query()->create(['branch_id' => $branch->id, 'name' => 'Back']), 0, $owner);
    expect($short->close($session2, 150, $owner)->variance_minor)->toBe(150); // counted 150, expected 0
});

it('new POS (behind pos.new_ui) renders the 3-panel board and adds to the cart', function (): void {
    ['owner' => $owner, 'branch' => $branch, 'register' => $register, 'dish' => $dish] = posFixture();
    app(TenantSettings::class)->set('pos.new_ui', true, $branch);
    app(RegisterSessions::class)->open($register, 10000, $owner);

    Livewire::test(Pos::class)
        ->set('registerId', $register->id)
        ->assertSee('Pay & Fire')
        ->set('orderType', 'pickup')
        ->call('add', $dish->id)
        ->assertSet('cart.0.quantity', 1);
});

it('new POS: owner creates a register inline, and closing computes the X/Z variance', function (): void {
    ['owner' => $owner, 'branch' => $branch] = posFixture();
    app(TenantSettings::class)->set('pos.new_ui', true, $branch);
    \App\Models\Register::query()->delete();

    $c = Livewire::test(Pos::class)
        ->set('registerName', 'Patio till')->call('createRegister');
    $register = \App\Models\Register::query()->where('name', 'Patio till')->sole();
    expect($register->branch_id)->toBe($branch->id);

    app(RegisterSessions::class)->open($register, 5000, $owner);
    $c->set('registerId', $register->id)->set('closeCount', '55.00')->call('closeRegister');
    // 5000 float, no sales → expected 5000; counted 5500 → +500 variance.
    $session = \App\Models\PosSession::query()->where('register_id', $register->id)->latest('id')->first();
    expect($session->variance_minor)->toBe(500)->and($session->closed_at)->not->toBeNull();
});

// ---- Phase 2: order types, customers, tables ----

it('POS delivery: a chosen zone sets the fee; an out-of-zone address is blocked', function (): void {
    ['owner' => $owner, 'branch' => $branch, 'register' => $register, 'dish' => $dish] = posFixture();
    app(RegisterSessions::class)->open($register, 10000, $owner);
    $zone = \App\Models\DeliveryZone::query()->create(['branch_id' => $branch->id, 'name' => 'Zone A', 'type' => \App\Enums\DeliveryZoneType::Radius, 'radius_meters' => 5000, 'fee_minor' => 500, 'min_order_minor' => 0, 'is_active' => true, 'priority' => 1]);

    Livewire::test(Pos::class)->set('registerId', $register->id)->set('orderType', 'delivery')
        ->call('add', $dish->id)->set('deliveryZoneId', null)->call('send')->assertHasErrors('deliveryZoneId');

    Livewire::test(Pos::class)->set('registerId', $register->id)->set('orderType', 'delivery')
        ->call('add', $dish->id)->set('deliveryZoneId', $zone->id)->set('deliveryAddress', '1 Main St')->call('send');

    $order = Order::query()->where('type', \App\Enums\OrderType::Delivery)->latest('id')->first();
    expect($order->delivery_fee_minor)->toBe(500)
        ->and($order->delivery_address)->toBe('1 Main St');
});

it('POS tables: transfer moves the order, and merge/unmerge records a TableMerge', function (): void {
    ['owner' => $owner, 'branch' => $branch, 'register' => $register] = posFixture();
    app(RegisterSessions::class)->open($register, 0, $owner);
    $a = \App\Models\DiningTable::factory()->create(['branch_id' => $branch->id, 'name' => 'A1']);
    $b = \App\Models\DiningTable::factory()->create(['branch_id' => $branch->id, 'name' => 'B1']);
    $order = Order::factory()->create(['branch_id' => $branch->id, 'type' => \App\Enums\OrderType::DineIn, 'dining_table_id' => $a->id, 'table_name' => 'A1', 'status' => OrderStatus::New]);

    $c = Livewire::test(Pos::class)->set('registerId', $register->id)->set('orderId', $order->id)
        ->call('moveTable', $b->id);
    expect($order->refresh()->dining_table_id)->toBe($b->id);

    $c->set('mergePick', [$a->id, $b->id])->call('mergeTables');
    $merge = \App\Models\TableMerge::query()->whereNull('ended_at')->latest('id')->first();
    expect($merge->primary_table_id)->toBe($a->id)
        ->and($merge->table_ids)->toBe([$a->id, $b->id]);

    $c->call('unmergeTables', $a->id);
    expect($merge->refresh()->ended_at)->not->toBeNull();
});

it('POS orders: an incoming online order can be accepted with a prep time or rejected with a reason', function (): void {
    ['owner' => $owner, 'branch' => $branch, 'register' => $register] = posFixture();
    app(RegisterSessions::class)->open($register, 0, $owner);
    $online = Order::factory()->create(['branch_id' => $branch->id, 'channel' => \App\Enums\OrderChannel::Website, 'status' => OrderStatus::New]);
    $reject = Order::factory()->create(['branch_id' => $branch->id, 'channel' => \App\Enums\OrderChannel::Website, 'status' => OrderStatus::New]);

    $c = Livewire::test(Pos::class)->set('registerId', $register->id);
    $c->call('acceptOrder', $online->id, 15);
    expect($online->refresh()->status)->toBe(OrderStatus::Accepted)
        ->and($online->estimated_ready_at)->not->toBeNull();

    $c->call('rejectOrder', $reject->id, 'Kitchen closed');
    expect($reject->refresh()->status)->toBe(OrderStatus::Cancelled);
});

// ---- Phase 3: kitchen rounds, void, cancel ----

it('POS kitchen: items sent after the first round fire as a new round, old items keep their status', function (): void {
    ['owner' => $owner, 'register' => $register, 'dish' => $dish] = posFixture();
    app(RegisterSessions::class)->open($register, 0, $owner);

    $c = Livewire::test(Pos::class)->set('registerId', $register->id)->set('orderType', 'pickup')
        ->call('add', $dish->id)->call('send');
    $order = Order::query()->latest('id')->first();
    $order->items()->update(['kitchen_status' => 'ready', 'prepared_at' => now()]);

    $c->call('add', $dish->id)->call('send');
    $order->refresh();

    expect($order->items->pluck('batch')->unique()->sort()->values()->all())->toBe([1, 2])
        ->and($order->items->where('batch', 2)->first()->kitchen_status)->toBe('new')   // new round fires
        ->and($order->items->where('batch', 1)->first()->kitchen_status)->toBe('ready'); // already-ready stays
});

it('POS void: a manager voids a sent line and the order total drops', function (): void {
    ['owner' => $owner, 'register' => $register, 'dish' => $dish] = posFixture();
    // A second dish so the order still has a live line after one is voided (the last line cannot be voided).
    $other = MenuItem::query()->create(['menu_category_id' => $dish->menu_category_id, 'name' => ['en' => 'Suya'], 'price_minor' => 1500, 'is_active' => true]);
    app(RegisterSessions::class)->open($register, 0, $owner);

    $c = Livewire::test(Pos::class)->set('registerId', $register->id)->set('orderType', 'pickup')
        ->call('add', $dish->id)->call('add', $other->id)->call('send');
    $order = Order::query()->latest('id')->first();
    $item = $order->items->firstWhere('menu_item_id', $dish->id);
    $before = $order->total_minor;

    $c->set('orderId', $order->id)->call('voidItem', $item->id, 'Wrong dish');

    expect($item->refresh()->kitchen_status)->toBe('void')
        ->and($order->refresh()->total_minor)->toBe($before - $item->total_minor);
});

it('POS cancel: a sent order needs a reason, then it is cancelled', function (): void {
    ['owner' => $owner, 'register' => $register, 'dish' => $dish] = posFixture();
    app(RegisterSessions::class)->open($register, 0, $owner);
    $reason = \App\Models\Reason::query()->create(['type' => \App\Enums\ReasonType::Cancel, 'label' => ['en' => 'Customer left'], 'is_active' => true]);

    $c = Livewire::test(Pos::class)->set('registerId', $register->id)->set('orderType', 'pickup')
        ->call('add', $dish->id)->call('send');
    $order = Order::query()->latest('id')->first();

    $c->set('orderId', $order->id)->set('cancelReason', null)->call('cancelOrder')->assertHasErrors('cancelReason');
    $c->set('cancelReason', $reason->id)->call('cancelOrder');

    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled);
});

// ---- Phase 4: discounts, tip/service, payments, refunds ----

function posMajor(int $minor): string
{
    return number_format($minor / 100, 2, '.', '');
}

/** Open an order via the till and return [component, order]. */
function posSentOrder(array $fx): array
{
    app(RegisterSessions::class)->open($fx['register'], 0, $fx['owner']);
    $c = Livewire::test(Pos::class)->set('registerId', $fx['register']->id)->set('orderType', 'pickup')
        ->call('add', $fx['dish']->id)->call('add', $fx['dish']->id)->call('send');

    return [$c, Order::query()->latest('id')->first()];
}

it('POS split payment: part cash + part card sums to the total and pays the order', function (): void {
    $fx = posFixture();
    [$c, $order] = posSentOrder($fx);
    $half = intdiv($order->total_minor, 2);

    $c->set('orderId', $order->id)->set('payMethod', 'cash')->set('payAmount', posMajor($half))->call('pay');
    $c->set('payMethod', 'card')->set('payAmount', posMajor($order->total_minor - $half))->call('pay');

    expect($order->refresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and((int) $order->payments()->where('status', PaymentStatus::Paid)->sum('amount_minor'))->toBe($order->total_minor);
});

it('POS cash: change due is tendered minus the amount due', function (): void {
    $fx = posFixture();
    [$c, $order] = posSentOrder($fx);

    $c->set('orderId', $order->id)->set('payMethod', 'cash')->set('payAmount', posMajor($order->total_minor + 500))->call('pay')
        ->assertSet('paidChange', 500);
});

it('POS gift card: a partial balance pays part of the order, leaving the rest due', function (): void {
    $fx = posFixture();
    [$c, $order] = posSentOrder($fx); // total well over $5
    $card = app(\App\Support\Growth\GiftCards::class)->issue(500);

    $c->set('orderId', $order->id)->set('payMethod', 'gift_card')->set('giftCode', $card->code)->set('payAmount', posMajor($order->total_minor))->call('pay');

    expect((int) $order->payments()->where('method', 'gift_card')->sum('amount_minor'))->toBe(500)
        ->and($order->refresh()->payment_status)->toBe(PaymentStatus::Pending);
});

it('POS refund: a full refund reverses the payment and marks the order refunded', function (): void {
    $fx = posFixture();
    [$c, $order] = posSentOrder($fx);
    $c->set('orderId', $order->id)->set('payMethod', 'cash')->set('payAmount', posMajor($order->total_minor))->call('pay');

    $c->set('refundAmount', posMajor($order->total_minor))->set('refundReason', 'Wrong order')->call('refundOrder');

    expect($order->refresh()->refunded_minor)->toBe($order->total_minor)
        ->and($order->payment_status)->toBe(PaymentStatus::Refunded);
});

it('POS pay then kitchen: paying in full settles payment but leaves the ticket for the kitchen to complete', function (): void {
    $fx = posFixture();
    app(\App\Support\Settings\TenantSettings::class)->set('pos.new_ui', true, $fx['branch']);
    [$c, $order] = posSentOrder($fx);

    $c->set('orderId', $order->id)->set('payMethod', 'cash')->set('payAmount', posMajor($order->total_minor))->call('pay');

    // Payment is decoupled from fulfilment: the order is Paid but still open on the KDS until it is bumped.
    expect($order->refresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($order->status)->not->toBe(OrderStatus::Completed);
});

// ---- Phase 5: cash history, incoming-order chime ----

it('POS cash movement history lists the session pay-ins and pay-outs', function (): void {
    ['owner' => $owner, 'register' => $register] = posFixture();
    app(RegisterSessions::class)->open($register, 10000, $owner);

    $c = Livewire::test(Pos::class)->set('registerId', $register->id)
        ->set('cashType', 'in')->set('cashAmount', '5.00')->call('moveCash')
        ->set('cashType', 'out')->set('cashAmount', '3.00')->call('moveCash');

    expect($c->instance()->cashMovements())->toHaveCount(2);
});

it('POS incoming: a new online order makes the poll ring the chime and the badge count', function (): void {
    ['owner' => $owner, 'branch' => $branch, 'register' => $register] = posFixture();
    app(RegisterSessions::class)->open($register, 0, $owner);

    $c = Livewire::test(Pos::class)->set('registerId', $register->id);
    expect($c->instance()->incomingCount())->toBe(0);

    Order::factory()->create(['branch_id' => $branch->id, 'channel' => \App\Enums\OrderChannel::Website, 'status' => OrderStatus::New, 'placed_at' => now()]);

    $c->call('pollIncoming')->assertDispatched('pos-new-order');
    expect($c->instance()->incomingCount())->toBe(1);
});

it('POS payment is idempotent: the same key twice makes one payment', function (): void {
    ['owner' => $owner, 'branch' => $branch] = posFixture();
    $order = Order::factory()->create(['branch_id' => $branch->id, 'subtotal_minor' => 1000, 'total_minor' => 1000, 'status' => OrderStatus::New]);

    $p1 = app(TakePayment::class)->pay($order, 'card', 1000, by: $owner, idempotencyKey: 'dup-1');
    $p2 = app(TakePayment::class)->pay($order, 'card', 1000, by: $owner, idempotencyKey: 'dup-1');

    expect($p2->id)->toBe($p1->id)
        ->and(OrderPayment::query()->where('order_id', $order->id)->count())->toBe(1);
});
