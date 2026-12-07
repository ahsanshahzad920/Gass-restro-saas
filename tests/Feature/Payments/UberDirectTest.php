<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentGateway;
use App\Enums\TenantRole;
use App\Filament\Restaurant\Pages\DeliverySettings;
use App\Livewire\Site\CheckoutPage;
use App\Models\Branch;
use App\Models\Integration;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Tenant;
use App\Support\Delivery\UberDirect;
use App\Support\Payments\RestaurantPayments;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function fakeUber(bool $inRange = true): void
{
    Http::fake([
        'auth.uber.com/*' => Http::response(['access_token' => 'UBER', 'expires_in' => 2592000]),
        'api.uber.com/v1/customers/cust_1/delivery_quotes' => $inRange
            ? Http::response(['id' => 'dqt_1', 'fee' => 899, 'currency' => 'aud', 'duration' => 35, 'expires' => now()->addMinutes(15)->toIso8601String()])
            : Http::response(['code' => 'address_undeliverable', 'message' => 'The specified location is not in a deliverable area.'], 400),
        'api.uber.com/v1/customers/cust_1/deliveries' => Http::response(['id' => 'del_1', 'status' => 'pending', 'tracking_url' => 'https://www.ubereats.com/orders/del_1', 'courier' => null]),
        'api.uber.com/v1/customers/cust_1/deliveries/*/cancel' => Http::response(['id' => 'del_1', 'status' => 'canceled']),
        'api.stripe.com/v1/account' => Http::response(['id' => 'acct_1']),
        'api.stripe.com/v1/webhook_endpoints' => Http::response(['id' => 'we_1', 'secret' => 'whsec_1']),
        'api.stripe.com/v1/payment_intents' => Http::response(['id' => 'pi_9', 'client_secret' => 'pi_9_secret']),
    ]);
}

/** Uber Direct connected for the main branch (with an address) and Stripe connected. */
function deliveryReady(Tenant $tenant, string $dispatch = 'immediate', string $payer = 'customer'): void
{
    tenancy()->initialize($tenant);
    $branch = Branch::query()->where('is_default', true)->firstOrFail();
    $branch->forceFill(['address_line1' => '1 Smith St', 'city' => 'Fitzroy', 'region' => 'VIC', 'postal_code' => '3065', 'country_code' => 'AU', 'phone' => '+61 3 9000 0000'])->save();
    (new Integration)->forceFill(['provider' => UberDirect::PROVIDER, 'branch_id' => $branch->id, 'driver' => 'live', 'is_enabled' => true, 'config' => [
        'customer_id' => 'cust_1', 'client_id' => 'cid', 'client_secret' => 'sec', 'signing_key' => 'sign', 'test_mode' => '1', 'status' => 'connected',
        'fee_payer' => $payer, 'dispatch' => $dispatch, 'min_order_minor' => '1000', 'free_over_minor' => null,
    ]])->save();
    app(RestaurantPayments::class)->save(PaymentGateway::Stripe, ['is_enabled' => true, 'is_test_mode' => true, 'publishable' => 'pk_test_x', 'secret' => 'sk_test_x']);
}

function deliveryCheckout(): Testable
{
    $category = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Suya'], 'price_minor' => 1500, 'is_active' => true]);

    return Livewire::test(CheckoutPage::class)
        ->set('cart', [['item' => $dish->id, 'name' => 'Suya', 'variation' => null, 'addons' => [], 'quantity' => 1, 'unit' => 1500, 'note' => '']])
        ->set('name', 'Ada')->set('phone', '+61 400 000 000')
        ->set('mode', 'delivery')
        ->set('address', ['street' => '10 Brunswick St', 'street2' => '', 'city' => 'Fitzroy', 'state' => 'VIC', 'postcode' => '3065', 'instructions' => '']);
}

it('offers delivery only when Uber Direct, the branch address and online payment are all set', function (): void {
    fakeUber();
    $tenant = withAllModules(restaurant());
    tenancy()->initialize($tenant);
    expect(Livewire::test(CheckoutPage::class)->instance()->deliveryAvailable())->toBeFalse();

    deliveryReady($tenant);
    expect(Livewire::test(CheckoutPage::class)->instance()->deliveryAvailable())->toBeTrue();
});

it('quotes the fee and ETA, adds it to the total, and pay at pickup is not offered for delivery', function (): void {
    fakeUber();
    deliveryReady(withAllModules(restaurant()));

    $page = deliveryCheckout()->call('getQuote')->assertHasNoErrors()->assertSet('quote.fee', 899)->assertSet('quote.minutes', 35);
    expect($page->instance()->total())->toBe(1500 + 899)->and($page->instance()->methods())->not->toContain('counter');
});

it('says clearly when the address is out of range', function (): void {
    fakeUber(inRange: false);
    deliveryReady(withAllModules(restaurant()));

    deliveryCheckout()->call('getQuote')->assertHasErrors(['address'])->assertSee(__('Sorry, we cannot deliver to this address. Try pickup instead.'));
});

it('splits the fee or makes it free when the owner chose so', function (): void {
    fakeUber();
    deliveryReady(withAllModules(restaurant()), payer: 'split');
    $i = app(UberDirect::class)->integration();

    expect(app(UberDirect::class)->customerFee($i, 899, 1500))->toBe(450);
    $i->forceFill(['config' => [...$i->config, 'free_over_minor' => '1000']])->save();
    expect(app(UberDirect::class)->customerFee($i->refresh(), 899, 1500))->toBe(0);
});

it('books the courier after payment, follows Uber webhooks, and cancels', function (): void {
    fakeUber();
    $tenant = withAllModules(restaurant());
    deliveryReady($tenant, dispatch: 'immediate');

    deliveryCheckout()->call('getQuote')->set('pay', 'stripe')->call('place')->assertHasNoErrors();
    $order = Order::query()->latest('id')->firstOrFail();
    expect($order->type)->toBe(OrderType::Delivery)->and($order->delivery_fee_minor)->toBe(899)
        ->and($order->status)->toBe(OrderStatus::AwaitingPayment)->and($order->delivery_provider_id)->toBeNull();

    app(RestaurantPayments::class)->markPaid($order, PaymentGateway::Stripe, 'pi_9', $order->total_minor);
    $order->refresh();
    expect($order->delivery_provider_id)->toBe('del_1')->and($order->delivery_tracking_url)->toContain('del_1');
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/deliveries') && $r['quote_id'] === 'dqt_1' && $r['external_id'] === $order->reference
        && isset($r['test_specifications']));

    $ulid = app(UberDirect::class)->integration()->ulid;
    $body = json_encode(['kind' => 'event.delivery_status', 'data' => ['id' => 'del_1', 'status' => 'pickup', 'courier' => ['name' => 'Sam']]]);
    tenancy()->end();
    $this->call('POST', central('webhooks/uber-direct/'.$ulid), server: ['HTTP_X_UBER_SIGNATURE' => hash_hmac('sha256', $body, 'sign'), 'CONTENT_TYPE' => 'application/json'], content: $body)->assertOk();
    $this->call('POST', central('webhooks/uber-direct/'.$ulid), server: ['HTTP_X_UBER_SIGNATURE' => 'bad', 'CONTENT_TYPE' => 'application/json'], content: $body)->assertStatus(400);

    $tenant->run(function () use ($order): void {
        $order->refresh();
        expect($order->delivery_status)->toBe('pickup')->and($order->courier_name)->toBe('Sam');
        app(UberDirect::class)->cancel($order);
        expect($order->refresh()->delivery_status)->toBe('canceled');
    });
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'deliveries/del_1/cancel'));
});

it('shows Uber Direct keys to the owner only; a manager sees and saves just the delivery rules', function (): void {
    fakeUber();
    $tenant = withAllModules(restaurant());
    deliveryReady($tenant);

    inPanel($tenant, staffOf($tenant, TenantRole::Manager->value));
    Livewire::test(DeliverySettings::class)
        ->assertOk()->assertDontSee(__('Client secret'))->assertDontSee('cust_1')->assertSee(__('Who pays the delivery fee'))
        ->set('data.fee_payer', 'restaurant')->call('save');
    $config = app(UberDirect::class)->integration()->config;
    expect($config['fee_payer'])->toBe('restaurant')->and($config['client_secret'])->toBe('sec')->and($config['status'])->toBe('connected');

    inPanel($tenant);
    Livewire::test(DeliverySettings::class)->assertSee(__('Client secret'));
});
