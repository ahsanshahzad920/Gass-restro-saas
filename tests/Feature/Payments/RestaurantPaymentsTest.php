<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\TenantRole;
use App\Filament\Restaurant\Pages\OnlinePayments;
use App\Livewire\Site\CheckoutPage;
use App\Models\Activity;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Tenant;
use App\Models\TenantGateway;
use App\Models\WebhookEvent;
use App\Support\Payments\RestaurantPayments;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/** Stripe answers for any account; the secret key decides which restaurant is calling. */
function fakeStripe(string $account = 'acct_1'): void
{
    Http::fake([
        'api.stripe.com/v1/account' => fn (HttpRequest $r) => str_contains($r->header('Authorization')[0] ?? '', 'sk_test_bad')
            ? Http::response(['error' => ['message' => 'Invalid API Key provided']], 401)
            : Http::response(['id' => $account, 'settings' => ['dashboard' => ['display_name' => 'Baobab Pty']]]),
        'api.stripe.com/v1/webhook_endpoints' => Http::response(['id' => 'we_'.$account, 'secret' => 'whsec_'.$account]),
        'api.stripe.com/v1/webhook_endpoints/*' => Http::response(['deleted' => true]),
        'api.stripe.com/v1/payment_intents' => Http::response(['id' => 'pi_123', 'client_secret' => 'pi_123_secret_abc']),
        'api.stripe.com/v1/payment_intents/*' => Http::response(['id' => 'pi_123', 'status' => 'succeeded', 'amount_received' => 1500, 'client_secret' => 'pi_123_secret_abc']),
        'api.stripe.com/v1/refunds' => Http::response(['id' => 're_1', 'status' => 'succeeded']),
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'A21']),
        'api-m.sandbox.paypal.com/v1/notifications/webhooks' => Http::response(['id' => 'WH-1']),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'PP-ORDER-1']),
        'api-m.sandbox.paypal.com/v2/checkout/orders/*/capture' => fn (HttpRequest $r) => Http::response(['status' => 'COMPLETED', 'purchase_units' => [['reference_id' => 'x', 'payments' => ['captures' => [['id' => 'CAP-1', 'status' => 'COMPLETED', 'amount' => ['value' => '15.00']]]]]]]),
        'api-m.sandbox.paypal.com/v2/payments/captures/*/refund' => Http::response(['id' => 'PPR-1', 'status' => 'COMPLETED']),
    ]);
}

function connectStripe(Tenant $tenant, string $secret = 'sk_test_aaa111'): void
{
    $tenant->run(fn () => app(RestaurantPayments::class)->save(PaymentGateway::Stripe, ['is_enabled' => true, 'is_test_mode' => true, 'publishable' => 'pk_test_x', 'secret' => $secret]));
}

/** A one-dish cart on the checkout page, filled in. */
function payCheckout(Tenant $tenant, string $pay): Testable
{
    tenancy()->initialize($tenant);
    $category = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Suya'], 'price_minor' => 1500, 'is_active' => true]);

    return Livewire::test(CheckoutPage::class)
        ->set('cart', [['item' => $dish->id, 'name' => 'Suya', 'variation' => null, 'addons' => [], 'quantity' => 1, 'unit' => 1500, 'note' => '']])
        ->set('name', 'Ada')->set('phone', '+61 400 000 000')->set('pay', $pay);
}

function signedStripe(string $payload, string $secret): array
{
    $t = time();

    return ['Stripe-Signature' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$payload, $secret), 'Content-Type' => 'application/json'];
}

it('connects Stripe: real test call, webhook registered, secrets encrypted, last 4 only', function (): void {
    fakeStripe();
    $tenant = restaurant();
    connectStripe($tenant);

    $tenant->run(function (): void {
        $row = TenantGateway::query()->where('gateway', 'stripe')->firstOrFail();
        expect($row->status)->toBe('connected')->and($row->account_name)->toBe('Baobab Pty')
            ->and($row->credentials['webhook_id'])->toBe('we_acct_1')->and($row->credentials['webhook_secret'])->toBe('whsec_acct_1')
            ->and(app(RestaurantPayments::class)->hint(PaymentGateway::Stripe, 'secret'))->toBe('…a111')
            ->and($row->toArray())->not->toHaveKey('credentials');
        $raw = (string) DB::table('tenant_gateways')->where('id', $row->id)->value('credentials');
        expect($raw)->not->toContain('sk_test_aaa111')->not->toContain('whsec_');
    });
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'webhook_endpoints') && str_contains($r->body(), urlencode('/webhooks/stripe/'.$tenant->ulid)) && str_contains($r->body(), 'payment_intent.succeeded'));
});

it('rejects invalid keys and keys of the wrong mode', function (): void {
    fakeStripe();
    $tenant = restaurant();

    connectStripe($tenant);
    expect(fn () => connectStripe($tenant, 'sk_test_bad'))->toThrow(ValidationException::class);
    // The failing key is not stored: the working one stays.
    $tenant->run(fn () => expect(TenantGateway::query()->where('gateway', 'stripe')->firstOrFail()->credentials['secret'])->toBe('sk_test_aaa111'));

    expect(fn () => $tenant->run(fn () => app(RestaurantPayments::class)->save(PaymentGateway::Stripe, ['is_enabled' => true, 'is_test_mode' => true, 'publishable' => 'pk_live_x', 'secret' => 'sk_live_x'])))
        ->toThrow(ValidationException::class, 'test mode but entered live keys');
});

it('deletes the old webhook when the keys change', function (): void {
    fakeStripe();
    $tenant = restaurant();
    connectStripe($tenant);
    connectStripe($tenant, 'sk_test_bbb222');

    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), 'webhook_endpoints/we_acct_1'));
});

it('pays by card with the right restaurant\'s keys; the webhook marks it paid once; the KDS only sees paid orders', function (): void {
    fakeStripe();
    $other = restaurant('other-place');
    connectStripe($other, 'sk_test_other99');
    $tenant = withAllModules(restaurant());
    connectStripe($tenant, 'sk_test_mine11');

    payCheckout($tenant, 'stripe')->call('place')->assertHasNoErrors()->assertSet('clientSecret', 'pi_123_secret_abc');
    $order = Order::query()->latest('id')->firstOrFail();
    expect($order->status)->toBe(OrderStatus::AwaitingPayment)->and($order->payment_reference)->toBe('pi_123');
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'payment_intents') && ($r->header('Authorization')[0] ?? '') === 'Bearer sk_test_mine11');
    Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'payment_intents') && ($r->header('Authorization')[0] ?? '') === 'Bearer sk_test_other99');

    $payload = json_encode(['id' => 'evt_1', 'type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => 'pi_123', 'amount_received' => $order->total_minor]]]);
    $secret = (string) TenantGateway::query()->where('gateway', 'stripe')->firstOrFail()->credentials['webhook_secret'];
    tenancy()->end();
    $this->call('POST', central('webhooks/stripe/'.$tenant->ulid), server: collect(signedStripe($payload, $secret))->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all(), content: $payload)->assertOk();
    $this->call('POST', central('webhooks/stripe/'.$tenant->ulid), server: collect(signedStripe($payload, $secret))->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all(), content: $payload)->assertJson(['duplicate' => true]);
    $this->call('POST', central('webhooks/stripe/'.$tenant->ulid), server: ['HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=bad'], content: $payload)->assertStatus(400);

    $tenant->run(function () use ($order): void {
        $order->refresh();
        expect($order->status)->toBe(OrderStatus::New)->and($order->payment_status)->toBe(PaymentStatus::Paid)
            ->and(OrderPayment::query()->where('order_id', $order->id)->count())->toBe(1)
            ->and(WebhookEvent::query()->where('event_id', 'evt_1')->count())->toBe(1);
    });
});

it('pays with PayPal: order created and captured on the server', function (): void {
    fakeStripe();
    $tenant = withAllModules(restaurant());
    $tenant->run(fn () => app(RestaurantPayments::class)->save(PaymentGateway::PayPal, ['is_enabled' => true, 'is_test_mode' => true, 'client_id' => 'AB', 'secret' => 'CD']));

    $page = payCheckout($tenant, 'paypal')->call('paypalStart')->assertHasNoErrors();
    expect(Order::query()->latest('id')->firstOrFail()->payment_reference)->toBe('PP-ORDER-1');
    $page->call('paypalCapture', 'PP-ORDER-1')->assertHasNoErrors();

    $order = Order::query()->latest('id')->firstOrFail();
    expect($order->payment_status)->toBe(PaymentStatus::Paid)->and($order->status)->toBe(OrderStatus::New)
        ->and(OrderPayment::query()->where('order_id', $order->id)->value('gateway_reference'))->toBe('CAP-1');
});

it('refunds part of an online payment on the restaurant\'s Stripe account', function (): void {
    fakeStripe();
    $tenant = withAllModules(restaurant());
    connectStripe($tenant);
    payCheckout($tenant, 'stripe')->call('place');
    $order = Order::query()->latest('id')->firstOrFail();
    app(RestaurantPayments::class)->markPaid($order, PaymentGateway::Stripe, 'pi_123', $order->total_minor);

    app(RestaurantPayments::class)->refund(OrderPayment::query()->where('order_id', $order->id)->firstOrFail(), 500, 'Cold');

    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'refunds') && str_contains($r->body(), 'amount=500') && str_contains($r->body(), 'payment_intent=pi_123'));
    expect($order->refresh()->refunded_minor)->toBe(500)->and($order->payment_status)->toBe(PaymentStatus::PartiallyRefunded);
});

it('lets only the owner open the payments page', function (): void {
    $tenant = restaurant();
    inPanel($tenant);
    expect(OnlinePayments::canAccess())->toBeTrue();

    inPanel($tenant, staffOf($tenant, TenantRole::Manager->value));
    expect(OnlinePayments::canAccess())->toBeFalse();
});

it('removes the keys: webhook deleted, keys forgotten, method off, audit-logged', function (): void {
    fakeStripe();
    $tenant = restaurant();
    connectStripe($tenant);

    $tenant->run(function (): void {
        app(RestaurantPayments::class)->remove(PaymentGateway::Stripe);
        $row = TenantGateway::query()->where('gateway', 'stripe')->firstOrFail();
        expect($row->credentials)->toBeNull()->and($row->status)->toBe('not_set')->and($row->is_enabled)->toBeFalse()
            ->and(Activity::query()->where('event', 'payments.keys_removed')->exists())->toBeTrue();
    });
    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), 'webhook_endpoints/we_acct_1'));
});
