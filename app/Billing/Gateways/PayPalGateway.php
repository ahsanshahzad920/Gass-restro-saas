<?php

declare(strict_types=1);

namespace App\Billing\Gateways;

use App\Billing\BillingException;
use App\Billing\Contracts\PaymentGateway;
use App\Billing\SubscriptionService;
use App\Billing\WebhookPayload;
use App\Enums\BillingInterval;
use App\Enums\PaymentGateway as GatewayKey;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * PayPal Subscriptions over its REST API: catalog products, billing plans, the approval flow,
 * suspend/activate for "cancel at period end", sale refunds and verified webhooks.
 *
 * PayPal has no cancel-at-period-end, so that is a suspend; the billing:lifecycle command cancels it
 * when the paid period is over. Coupons reach PayPal only as a lower price for every payment
 * (duration "forever"); one-off and repeating coupons are Stripe-only.
 */
final readonly class PayPalGateway implements PaymentGateway
{
    /** @param array<string, mixed> $credentials */
    public function __construct(private array $credentials) {}

    public function key(): GatewayKey
    {
        return GatewayKey::PayPal;
    }

    public function configured(): bool
    {
        return ($this->credentials['client_id'] ?? '') !== '' && ($this->credentials['secret'] ?? '') !== '';
    }

    public function testConnection(): string
    {
        Cache::forget($this->tokenKey());
        $this->token();

        return 'PayPal ('.$this->mode().')';
    }

    public function syncPlan(Plan $plan): void
    {
        $ids = $plan->gateway_ids ?? [];
        $product = $ids['paypal'] ?? null;

        if ($product === null) {
            $product = (string) $this->call('post', 'v1/catalogs/products', ['name' => $plan->name, 'type' => 'SERVICE', 'category' => 'SOFTWARE'])['id'];
            $plan->forceFill(['gateway_ids' => [...$ids, 'paypal' => $product]])->save();
        }

        foreach ($plan->prices()->where('interval', '!=', BillingInterval::Lifetime)->get() as $price) {
            $this->planId($price, $product);
        }
    }

    public function checkout(Subscription $subscription, User $owner, string $successUrl, string $cancelUrl): string
    {
        $price = $subscription->planPrice;
        $body = [
            'plan_id' => $this->planId($price),
            'custom_id' => $subscription->ulid,
            'subscriber' => ['email_address' => $owner->email, 'name' => ['given_name' => $owner->name]],
            'application_context' => [
                'brand_name' => (string) config('app.name'),
                'user_action' => 'SUBSCRIBE_NOW',
                'shipping_preference' => 'NO_SHIPPING',
                'return_url' => $successUrl,
                'cancel_url' => $cancelUrl,
            ],
        ];
        if ($subscription->trial_ends_at !== null && $subscription->trial_ends_at->gt(now()->addDays(2))) {
            $body['start_time'] = $subscription->trial_ends_at->toIso8601ZuluString();
        }
        if ($subscription->coupon !== null && $subscription->coupon->duration === 'forever' && $subscription->coupon->usableFor($price)) {
            $body['plan'] = ['billing_cycles' => [['sequence' => 1, 'pricing_scheme' => ['fixed_price' => $this->amount($price->amount()->minus($subscription->coupon->discountOn($price)))]]]];
        }

        $remote = $this->call('post', 'v1/billing/subscriptions', $body);
        $subscription->tenant?->run(fn () => $subscription->forceFill(['gateway_subscription_id' => $remote['id']])->save());

        return $this->link($remote, 'approve') ?? throw new BillingException(__('PayPal did not return an approval link.'));
    }

    public function confirmReturn(Subscription $subscription, Request $request): void
    {
        if ($subscription->gateway_subscription_id !== null) {
            $this->apply($subscription, $this->call('get', 'v1/billing/subscriptions/'.$subscription->gateway_subscription_id));
        }
    }

    public function cancel(Subscription $subscription, bool $atPeriodEnd): void
    {
        $id = $subscription->gateway_subscription_id;
        $this->call('post', "v1/billing/subscriptions/{$id}/".($atPeriodEnd ? 'suspend' : 'cancel'), ['reason' => $atPeriodEnd ? 'Cancelled at period end' : 'Cancelled']);
    }

    public function resume(Subscription $subscription): void
    {
        $this->call('post', "v1/billing/subscriptions/{$subscription->gateway_subscription_id}/activate", ['reason' => 'Resumed']);
    }

    public function refresh(Subscription $subscription): void
    {
        $this->apply($subscription, $this->call('get', 'v1/billing/subscriptions/'.$subscription->gateway_subscription_id));
    }

    public function swap(Subscription $subscription, PlanPrice $price, string $returnUrl, bool $prorate = true): ?string
    {
        $remote = $this->call('post', "v1/billing/subscriptions/{$subscription->gateway_subscription_id}/revise", [
            'plan_id' => $this->planId($price),
            'application_context' => ['return_url' => $returnUrl, 'cancel_url' => $returnUrl, 'user_action' => 'CONTINUE'],
        ]);

        // PayPal asks the payer to approve a new price; the local plan changes when BILLING.SUBSCRIPTION.UPDATED arrives.
        return $this->link($remote, 'approve');
    }

    public function refund(SubscriptionPayment $payment, int $amountMinor): void
    {
        $this->call('post', "v1/payments/sale/{$payment->gateway_reference}/refund", [
            'amount' => ['total' => (new Money($amountMinor, $payment->currency_code))->toDecimal(), 'currency' => $payment->currency_code],
        ]);
    }

    public function manageUrl(Subscription $subscription, string $returnUrl): string
    {
        return $this->mode() === 'live' ? 'https://www.paypal.com/myaccount/autopay/' : 'https://www.sandbox.paypal.com/myaccount/autopay/';
    }

    public function parseWebhook(Request $request): WebhookPayload
    {
        $event = json_decode($request->getContent(), true);
        $webhookId = (string) ($this->credentials['webhook_id'] ?? '');
        if (! is_array($event) || $webhookId === '') {
            throw BillingException::invalidWebhook('missing webhook id or body');
        }

        $check = $this->call('post', 'v1/notifications/verify-webhook-signature', [
            'auth_algo' => $request->header('paypal-auth-algo'),
            'cert_url' => $request->header('paypal-cert-url'),
            'transmission_id' => $request->header('paypal-transmission-id'),
            'transmission_sig' => $request->header('paypal-transmission-sig'),
            'transmission_time' => $request->header('paypal-transmission-time'),
            'webhook_id' => $webhookId,
            'webhook_event' => $event,
        ]);
        if (($check['verification_status'] ?? '') !== 'SUCCESS') {
            throw BillingException::invalidWebhook('verification failed');
        }

        return new WebhookPayload((string) $event['id'], (string) $event['event_type'], $event);
    }

    public function handleWebhook(WebhookEvent $event): bool
    {
        $service = app(SubscriptionService::class);
        $resource = $event->payload['resource'] ?? [];

        switch ($event->event_type) {
            case 'BILLING.SUBSCRIPTION.ACTIVATED':
            case 'BILLING.SUBSCRIPTION.RE-ACTIVATED':
            case 'BILLING.SUBSCRIPTION.UPDATED':
            case 'BILLING.SUBSCRIPTION.SUSPENDED':
            case 'BILLING.SUBSCRIPTION.CANCELLED':
            case 'BILLING.SUBSCRIPTION.EXPIRED':
                $local = $service->findByGatewayId(GatewayKey::PayPal, $resource['id'] ?? null) ?? $service->find($resource['custom_id'] ?? null);
                if ($local === null) {
                    return false;
                }
                $this->apply($local, $resource);

                return true;

            case 'PAYMENT.SALE.COMPLETED':
                $local = $service->findByGatewayId(GatewayKey::PayPal, $resource['billing_agreement_id'] ?? null);
                if ($local === null) {
                    return false;
                }
                $remote = $this->call('get', 'v1/billing/subscriptions/'.$local->gateway_subscription_id);
                $currency = (string) ($resource['amount']['currency'] ?? $local->currency_code);
                $next = $remote['billing_info']['next_billing_time'] ?? null;
                $service->recordPayment(
                    $local,
                    Money::fromDecimal((string) ($resource['amount']['total'] ?? '0'), $currency)->minor,
                    $currency,
                    (string) $resource['id'],
                    isset($resource['create_time']) ? CarbonImmutable::parse($resource['create_time']) : null,
                    now()->toImmutable(),
                    $next !== null ? CarbonImmutable::parse($next) : ($local->interval === BillingInterval::Yearly ? now()->addYear() : now()->addMonth())->toImmutable(),
                );
                if (($remote['status'] ?? '') === 'ACTIVE' && $local->refresh()->status !== SubscriptionStatus::Active) {
                    $this->apply($local, $remote);
                }

                return true;

            case 'BILLING.SUBSCRIPTION.PAYMENT.FAILED':
                $local = $service->findByGatewayId(GatewayKey::PayPal, $resource['id'] ?? null);
                if ($local === null) {
                    return false;
                }
                $service->paymentFailed($local, $resource['billing_info']['last_failed_payment']['reason_code'] ?? null);

                return true;

            case 'PAYMENT.SALE.REFUNDED':
            case 'PAYMENT.SALE.REVERSED':
                $currency = (string) ($resource['amount']['currency'] ?? 'USD');
                $service->refunded(GatewayKey::PayPal, (string) ($resource['sale_id'] ?? ''), Money::fromDecimal(ltrim((string) ($resource['amount']['total'] ?? '0'), '-'), $currency)->minor, add: true);

                return true;
        }

        return false;
    }

    /**
     * Applies a PayPal subscription object to the local row.
     *
     * @param  array<string, mixed>  $remote
     */
    public function apply(Subscription $local, array $remote): void
    {
        $status = match ($remote['status'] ?? '') {
            'ACTIVE' => SubscriptionStatus::Active,
            // Our "cancel at period end" is a suspend; any other suspend means payments kept failing.
            'SUSPENDED' => $local->cancel_at_period_end ? $local->status : SubscriptionStatus::PastDue,
            'CANCELLED' => SubscriptionStatus::Canceled,
            'EXPIRED' => SubscriptionStatus::Expired,
            default => $local->status,
        };
        $last = $remote['billing_info']['last_payment']['time'] ?? null;
        $next = $remote['billing_info']['next_billing_time'] ?? null;

        app(SubscriptionService::class)->sync($local, [
            'status' => $status,
            'gateway_subscription_id' => (string) ($remote['id'] ?? $local->gateway_subscription_id),
            'current_period_starts_at' => $last !== null ? CarbonImmutable::parse($last) : $local->current_period_starts_at,
            'current_period_ends_at' => $next !== null ? CarbonImmutable::parse($next) : $local->current_period_ends_at,
            'plan_price' => isset($remote['plan_id']) ? PlanPrice::query()->where('gateway_ids->paypal', $remote['plan_id'])->first() : null,
        ]);
    }

    /** The PayPal plan for a price; a new one when the amount changed. */
    private function planId(PlanPrice $price, ?string $product = null): string
    {
        $ids = $price->gateway_ids ?? [];
        if (isset($ids['paypal']) && (int) ($ids['paypal_amount'] ?? -1) === $price->amount_minor) {
            return (string) $ids['paypal'];
        }

        $product ??= $price->plan->gateway_ids['paypal'] ?? null;
        if ($product === null) {
            $this->syncPlan($price->plan);

            return (string) ($price->refresh()->gateway_ids['paypal'] ?? throw new BillingException(__('Could not create the PayPal plan.')));
        }

        $new = (string) $this->call('post', 'v1/billing/plans', [
            'product_id' => $product,
            'name' => $price->plan->name.' · '.ucfirst($price->interval->value).' · '.$price->currency_code,
            'status' => 'ACTIVE',
            'billing_cycles' => [[
                'frequency' => ['interval_unit' => $price->interval === BillingInterval::Yearly ? 'YEAR' : 'MONTH', 'interval_count' => 1],
                'tenure_type' => 'REGULAR',
                'sequence' => 1,
                'total_cycles' => 0,
                'pricing_scheme' => ['fixed_price' => $this->amount($price->amount())],
            ]],
            'payment_preferences' => ['auto_bill_outstanding' => true, 'payment_failure_threshold' => 3],
        ])['id'];

        if (isset($ids['paypal'])) {
            rescue(fn () => $this->call('post', 'v1/billing/plans/'.$ids['paypal'].'/deactivate'), report: false);
        }
        $price->forceFill(['gateway_ids' => [...$ids, 'paypal' => $new, 'paypal_amount' => $price->amount_minor]])->save();

        return $new;
    }

    /** @return array{value: string, currency_code: string} */
    private function amount(Money $money): array
    {
        return ['value' => $money->toDecimal(), 'currency_code' => $money->currency];
    }

    /** @param array<string, mixed> $remote */
    private function link(array $remote, string $rel): ?string
    {
        foreach ($remote['links'] ?? [] as $link) {
            if (($link['rel'] ?? '') === $rel) {
                return (string) $link['href'];
            }
        }

        return null;
    }

    private function mode(): string
    {
        return ($this->credentials['mode'] ?? 'sandbox') === 'live' ? 'live' : 'sandbox';
    }

    private function base(): string
    {
        return $this->mode() === 'live' ? 'https://api-m.paypal.com/' : 'https://api-m.sandbox.paypal.com/';
    }

    private function tokenKey(): string
    {
        return 'paypal-token:'.md5($this->mode().($this->credentials['client_id'] ?? ''));
    }

    private function token(): string
    {
        if (! $this->configured()) {
            throw BillingException::notConfigured('PayPal');
        }

        return Cache::remember($this->tokenKey(), now()->addHours(8), function (): string {
            $response = Http::baseUrl($this->base())->asForm()->withBasicAuth((string) $this->credentials['client_id'], (string) $this->credentials['secret'])
                ->timeout(20)->post('v1/oauth2/token', ['grant_type' => 'client_credentials']);

            if ($response->failed()) {
                throw new BillingException('PayPal: '.($response->json('error_description') ?? 'HTTP '.$response->status()));
            }

            return (string) $response->json('access_token');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $data = []): array
    {
        try {
            $request = Http::baseUrl($this->base())->withToken($this->token())->acceptJson()->asJson()->timeout(20)->connectTimeout(5)
                ->withHeaders(['Prefer' => 'return=representation']);
            $response = $method === 'get' ? $request->get($path) : $request->{$method}($path, $data === [] ? (object) [] : $data);
        } catch (ConnectionException $e) {
            throw new BillingException(__('Could not reach PayPal. Try again.'), previous: $e);
        }

        if ($response->status() === 401) {
            Cache::forget($this->tokenKey());
        }
        if ($response->failed()) {
            throw new BillingException('PayPal: '.($response->json('details.0.description') ?? $response->json('message') ?? 'HTTP '.$response->status()));
        }

        return (array) ($response->json() ?? []);
    }
}
