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
use App\Models\PlatformCoupon;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Models\WebhookEvent;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Stripe Billing over its REST API (form-encoded, no SDK): products and prices, Checkout in
 * subscription mode, the customer portal for card changes, refunds and signed webhooks.
 */
final readonly class StripeGateway implements PaymentGateway
{
    private const string API = 'https://api.stripe.com/v1/';

    /** @param array<string, mixed> $credentials */
    public function __construct(private array $credentials) {}

    public function key(): GatewayKey
    {
        return GatewayKey::Stripe;
    }

    public function configured(): bool
    {
        return ($this->credentials['secret'] ?? '') !== '';
    }

    public function testConnection(): string
    {
        $account = $this->call('get', 'account');
        $mode = str_starts_with((string) $this->credentials['secret'], 'sk_live') ? 'live' : 'test';

        return ($account['settings']['dashboard']['display_name'] ?? $account['id'] ?? 'Stripe').' ('.$mode.')';
    }

    public function syncPlan(Plan $plan): void
    {
        $ids = $plan->gateway_ids ?? [];
        $product = $ids['stripe'] ?? null;

        if ($product === null) {
            $product = (string) $this->call('post', 'products', ['name' => $plan->name, 'metadata' => ['plan' => $plan->key]])['id'];
            $plan->forceFill(['gateway_ids' => [...$ids, 'stripe' => $product]])->save();
        } else {
            $this->call('post', "products/{$product}", ['name' => $plan->name, 'active' => $plan->is_active ? 'true' : 'false']);
        }

        foreach ($plan->prices()->where('interval', '!=', BillingInterval::Lifetime)->get() as $price) {
            $this->price($price, $product);
        }
    }

    public function checkout(Subscription $subscription, User $owner, string $successUrl, string $cancelUrl): string
    {
        $price = $subscription->planPrice;
        $priceId = $this->price($price);
        $customer = $subscription->gateway_customer_id ?? (string) $this->call('post', 'customers', [
            'email' => $owner->email,
            'name' => $subscription->tenant->name ?? $owner->name,
            'metadata' => ['tenant' => $subscription->tenant->ulid ?? ''],
        ])['id'];

        $subscription->tenant?->run(fn () => $subscription->forceFill(['gateway_customer_id' => $customer])->save());

        $data = [
            'mode' => 'subscription',
            'customer' => $customer,
            'client_reference_id' => $subscription->ulid,
            'line_items' => [['price' => $priceId, 'quantity' => 1]],
            'subscription_data' => ['metadata' => ['subscription' => $subscription->ulid]],
            'success_url' => $successUrl.(str_contains($successUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
        ];
        if ($subscription->trial_ends_at !== null && $subscription->trial_ends_at->gt(now()->addDays(2))) {
            $data['subscription_data']['trial_end'] = $subscription->trial_ends_at->getTimestamp();
        }
        if ($subscription->coupon !== null) {
            $data['discounts'] = [['coupon' => $this->coupon($subscription->coupon, $price->currency_code)]];
        }

        return (string) $this->call('post', 'checkout/sessions', $data)['url'];
    }

    public function confirmReturn(Subscription $subscription, Request $request): void
    {
        $session = (string) $request->query('session_id', '');
        if ($session === '') {
            return;
        }

        $remote = $this->call('get', "checkout/sessions/{$session}");
        if (($remote['client_reference_id'] ?? null) === $subscription->ulid && isset($remote['subscription'])) {
            $this->apply($subscription, $this->call('get', 'subscriptions/'.$remote['subscription']));
        }
    }

    public function cancel(Subscription $subscription, bool $atPeriodEnd): void
    {
        $id = $subscription->gateway_subscription_id;

        $atPeriodEnd
            ? $this->call('post', "subscriptions/{$id}", ['cancel_at_period_end' => 'true'])
            : $this->call('delete', "subscriptions/{$id}");
    }

    public function resume(Subscription $subscription): void
    {
        $this->call('post', "subscriptions/{$subscription->gateway_subscription_id}", ['cancel_at_period_end' => 'false']);
    }

    /** Asks Stripe to charge the open invoice of a past-due subscription again. */
    public function retryLatestInvoice(Subscription $subscription): void
    {
        $remote = $this->call('get', 'subscriptions/'.$subscription->gateway_subscription_id);
        $invoice = is_string($remote['latest_invoice'] ?? null) ? $remote['latest_invoice'] : throw new BillingException(__('Stripe has no open invoice for this subscription.'));
        $this->call('post', "invoices/{$invoice}/pay");
    }

    public function refresh(Subscription $subscription): void
    {
        $this->apply($subscription, $this->call('get', 'subscriptions/'.$subscription->gateway_subscription_id));
    }

    public function swap(Subscription $subscription, PlanPrice $price, string $returnUrl, bool $prorate = true): ?string
    {
        $remote = $this->call('get', "subscriptions/{$subscription->gateway_subscription_id}");
        $item = $remote['items']['data'][0]['id'] ?? throw new BillingException(__('Stripe returned a subscription without items.'));
        $upgrade = SubscriptionService::monthly($price) >= SubscriptionService::monthly($subscription->planPrice);

        $this->call('post', "subscriptions/{$subscription->gateway_subscription_id}", [
            'items' => [['id' => $item, 'price' => $this->price($price)]],
            // Upgrades are charged the difference now; a downgrade only happens at renewal, with nothing to prorate.
            'proration_behavior' => $upgrade && $prorate ? 'always_invoice' : 'none',
            'metadata' => ['subscription' => $subscription->ulid],
        ]);

        return null;
    }

    public function refund(SubscriptionPayment $payment, int $amountMinor): void
    {
        $ref = (string) $payment->gateway_reference;
        if (str_starts_with($ref, 'in_')) {
            $invoice = $this->call('get', "invoices/{$ref}", ['expand' => ['payments']]);
            $ref = (string) ($invoice['payment_intent'] ?? $invoice['payments']['data'][0]['payment']['payment_intent'] ?? $invoice['charge'] ?? '');
        }

        $this->call('post', 'refunds', [str_starts_with($ref, 'ch_') ? 'charge' : 'payment_intent' => $ref, 'amount' => $amountMinor]);
    }

    public function manageUrl(Subscription $subscription, string $returnUrl): ?string
    {
        if ($subscription->gateway_customer_id === null) {
            return null;
        }

        try {
            return (string) $this->call('post', 'billing_portal/sessions', ['customer' => $subscription->gateway_customer_id, 'return_url' => $returnUrl])['url'];
        } catch (BillingException) {
            return null; // The customer portal is not switched on in the Stripe dashboard.
        }
    }

    public function parseWebhook(Request $request): WebhookPayload
    {
        $secret = (string) ($this->credentials['webhook_secret'] ?? '');
        $header = (string) $request->header('Stripe-Signature');
        if ($secret === '' || $header === '') {
            throw BillingException::invalidWebhook('missing secret or signature');
        }

        $time = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't') {
                $time = (int) $v;
            } elseif ($k === 'v1') {
                $signatures[] = $v;
            }
        }

        $payload = $request->getContent();
        $expected = hash_hmac('sha256', $time.'.'.$payload, $secret);
        if ($time === null || abs(time() - $time) > 300 || ! array_filter($signatures, fn (string $s): bool => hash_equals($expected, $s))) {
            throw BillingException::invalidWebhook('bad signature');
        }

        $event = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);

        return new WebhookPayload((string) $event['id'], (string) $event['type'], $event);
    }

    public function handleWebhook(WebhookEvent $event): bool
    {
        $service = app(SubscriptionService::class);
        $object = $event->payload['data']['object'] ?? [];

        switch ($event->event_type) {
            case 'checkout.session.completed':
                $local = $service->find($object['client_reference_id'] ?? null);
                if ($local === null || ! isset($object['subscription'])) {
                    return false;
                }
                $this->apply($local, $this->call('get', 'subscriptions/'.$object['subscription']));

                return true;

            case 'customer.subscription.created':
            case 'customer.subscription.updated':
            case 'customer.subscription.deleted':
                $local = $service->findByGatewayId(GatewayKey::Stripe, $object['id'] ?? null) ?? $service->find($object['metadata']['subscription'] ?? null);
                if ($local === null) {
                    return false;
                }
                $this->apply($local, $object);

                return true;

            case 'invoice.paid':
                $local = $service->findByGatewayId(GatewayKey::Stripe, $object['subscription'] ?? $object['parent']['subscription_details']['subscription'] ?? null);
                if ($local === null || (int) ($object['amount_paid'] ?? 0) === 0) {
                    return $local !== null;
                }
                $line = $object['lines']['data'][0]['period'] ?? [];
                $discount = array_sum(array_column($object['total_discount_amounts'] ?? [], 'amount'));
                $service->recordPayment(
                    $local,
                    (int) $object['amount_paid'],
                    strtoupper((string) $object['currency']),
                    (string) ($object['payment_intent'] ?? $object['charge'] ?? $object['id']),
                    isset($object['status_transitions']['paid_at']) ? CarbonImmutable::createFromTimestamp($object['status_transitions']['paid_at']) : null,
                    isset($line['start']) ? CarbonImmutable::createFromTimestamp($line['start']) : null,
                    isset($line['end']) ? CarbonImmutable::createFromTimestamp($line['end']) : null,
                    (int) $discount,
                    (int) ($object['tax'] ?? 0),
                );

                return true;

            case 'invoice.payment_failed':
                $local = $service->findByGatewayId(GatewayKey::Stripe, $object['subscription'] ?? $object['parent']['subscription_details']['subscription'] ?? null);
                if ($local === null) {
                    return false;
                }
                $service->paymentFailed($local, $object['last_finalization_error']['message'] ?? null, (int) ($object['amount_due'] ?? 0) ?: null);

                return true;

            case 'charge.refunded':
                $service->refunded(GatewayKey::Stripe, (string) ($object['payment_intent'] ?? $object['id']), (int) ($object['amount_refunded'] ?? 0));

                return true;
        }

        return false;
    }

    /** @param array<string, mixed> $remote A Stripe subscription object */
    private function apply(Subscription $local, array $remote): void
    {
        $item = $remote['items']['data'][0] ?? [];
        $start = $remote['current_period_start'] ?? $item['current_period_start'] ?? null;
        $end = $remote['current_period_end'] ?? $item['current_period_end'] ?? null;
        $priceId = $item['price']['id'] ?? null;

        app(SubscriptionService::class)->sync($local, [
            'status' => match ($remote['status'] ?? '') {
                'trialing' => SubscriptionStatus::Trialing,
                'active' => SubscriptionStatus::Active,
                'past_due', 'unpaid' => SubscriptionStatus::PastDue,
                'canceled' => SubscriptionStatus::Canceled,
                'incomplete_expired' => SubscriptionStatus::Expired,
                default => SubscriptionStatus::Incomplete,
            },
            'gateway_subscription_id' => (string) $remote['id'],
            'gateway_customer_id' => is_string($remote['customer'] ?? null) ? $remote['customer'] : $local->gateway_customer_id,
            'current_period_starts_at' => $start !== null ? CarbonImmutable::createFromTimestamp($start) : $local->current_period_starts_at,
            'current_period_ends_at' => $end !== null ? CarbonImmutable::createFromTimestamp($end) : $local->current_period_ends_at,
            'trial_ends_at' => isset($remote['trial_end']) ? CarbonImmutable::createFromTimestamp($remote['trial_end']) : null,
            'cancel_at_period_end' => (bool) ($remote['cancel_at_period_end'] ?? false),
            'plan_price' => $priceId !== null ? PlanPrice::query()->where('gateway_ids->stripe', $priceId)->first() : null,
        ]);
    }

    /** The Stripe price id for a plan price; a new one when the amount changed (Stripe prices are immutable). */
    private function price(PlanPrice $price, ?string $product = null): string
    {
        $ids = $price->gateway_ids ?? [];
        if (isset($ids['stripe']) && (int) ($ids['stripe_amount'] ?? -1) === $price->amount_minor) {
            return (string) $ids['stripe'];
        }

        $product ??= $price->plan->gateway_ids['stripe'] ?? null;
        if ($product === null) {
            $this->syncPlan($price->plan);

            return (string) ($price->refresh()->gateway_ids['stripe'] ?? throw new BillingException(__('Could not create the Stripe price.')));
        }

        $new = (string) $this->call('post', 'prices', [
            'product' => $product,
            'unit_amount' => $price->amount_minor,
            'currency' => strtolower($price->currency_code),
            'recurring' => ['interval' => $price->interval === BillingInterval::Yearly ? 'year' : 'month'],
            'metadata' => ['plan_price' => (string) $price->id],
        ])['id'];

        if (isset($ids['stripe'])) {
            $this->call('post', 'prices/'.$ids['stripe'], ['active' => 'false']);
        }
        $price->forceFill(['gateway_ids' => [...$ids, 'stripe' => $new, 'stripe_amount' => $price->amount_minor]])->save();

        return $new;
    }

    private function coupon(PlatformCoupon $coupon, string $currency): string
    {
        $ids = $coupon->gateway_ids ?? [];
        $key = $coupon->type === 'percent' ? 'stripe' : 'stripe_'.$currency;
        if (isset($ids[$key])) {
            return (string) $ids[$key];
        }

        $data = ['name' => $coupon->code, 'duration' => $coupon->duration] + ($coupon->type === 'percent'
            ? ['percent_off' => (string) $coupon->percent]
            : ['amount_off' => (int) $coupon->amount_minor, 'currency' => strtolower($currency)]);
        if ($coupon->duration === 'repeating') {
            $data['duration_in_months'] = (int) $coupon->duration_months;
        }

        $id = (string) $this->call('post', 'coupons', $data)['id'];
        $coupon->forceFill(['gateway_ids' => [...$ids, $key => $id]])->save();

        return $id;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $data = []): array
    {
        try {
            $response = $this->http()->{$method}($path, $data);
        } catch (ConnectionException $e) {
            throw new BillingException(__('Could not reach Stripe. Try again.'), previous: $e);
        }

        if ($response->failed()) {
            throw new BillingException('Stripe: '.($response->json('error.message') ?? 'HTTP '.$response->status()));
        }

        return (array) $response->json();
    }

    private function http(): PendingRequest
    {
        if (! $this->configured()) {
            throw BillingException::notConfigured('Stripe');
        }

        return Http::baseUrl(self::API)->withToken((string) $this->credentials['secret'])->asForm()->acceptJson()->timeout(20)->connectTimeout(5);
    }
}
