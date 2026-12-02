<?php

declare(strict_types=1);

namespace App\Billing;

use App\Enums\BillingInterval;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway as GatewayKey;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PlanPrice;
use App\Models\PlatformCoupon;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\BillingNotice;
use App\Support\Modules\TenantModules;
use App\Support\Money\Money;
use App\Support\Platform\PlatformAlerts;
use App\Support\Settings\PlatformSettings;
use App\Support\Tenancy\TenantPlan;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * The one place a subscription changes. Gateways call it from webhooks; the Billing page, the
 * platform admin and /signup call it directly. Provider calls happen here before local changes,
 * so a refused card or API error leaves the local row as it was.
 */
final readonly class SubscriptionService
{
    public function __construct(private Gateways $gateways, private PlatformSettings $settings) {}

    public function find(?string $ulid): ?Subscription
    {
        return $ulid === null || $ulid === '' ? null : Subscription::withoutTenancy()->where('ulid', $ulid)->first();
    }

    public function findByGatewayId(GatewayKey $gateway, ?string $id): ?Subscription
    {
        return $id === null || $id === '' ? null : Subscription::withoutTenancy()->where('gateway', $gateway)->where('gateway_subscription_id', $id)->first();
    }

    /** The live subscription (trialing, active or past due) of a restaurant, else its latest one. */
    public function current(Tenant $tenant): ?Subscription
    {
        $all = Subscription::withoutTenancy()->with(['plan', 'planPrice', 'pendingPrice.plan', 'coupon'])->where('tenant_id', $tenant->id)->latest('id')->get();

        return $all->first(fn (Subscription $s): bool => $s->isLive()) ?? $all->first();
    }

    /** A free trial without a card. */
    public function startTrial(Tenant $tenant, PlanPrice $price, ?int $days = null): Subscription
    {
        $price->loadMissing('plan');
        $days ??= max(1, $price->plan->trial_days ?: (int) $this->settings->get('billing.trial_days', '14'));

        $subscription = $this->within($tenant, function () use ($price, $days): Subscription {
            $this->endLive(null, SubscriptionStatus::Canceled);
            $s = $this->fresh($price, GatewayKey::Offline);
            $s->forceFill(['status' => SubscriptionStatus::Trialing, 'trial_ends_at' => now()->addDays($days), 'current_period_starts_at' => now(), 'current_period_ends_at' => now()->addDays($days)])->save();

            return $s;
        });

        $this->changed($tenant);

        return $subscription;
    }

    /** An incomplete subscription and the hosted checkout URL to pay for it. */
    public function checkout(Tenant $tenant, PlanPrice $price, GatewayKey $gateway, ?PlatformCoupon $coupon = null): string
    {
        $owner = $tenant->owner ?? throw new BillingException(__('This restaurant has no owner.'));
        if (! in_array($gateway, app(Gateways::class)->available(), true)) {
            throw new BillingException(__('This payment method is not available right now. Choose another one.'));
        }
        $price->loadMissing('plan');
        $trial = $this->current($tenant);
        $subscription = $this->within($tenant, function () use ($price, $gateway, $coupon, $trial): Subscription {
            Subscription::query()->where('status', SubscriptionStatus::Incomplete)->update(['status' => SubscriptionStatus::Expired, 'ended_at' => now()]);
            $s = $this->fresh($price, $gateway);
            $s->platform_coupon_id = $coupon?->id;
            // Paying during a trial keeps the free days: the first charge waits for the trial end.
            $s->trial_ends_at = $trial?->onTrial() === true && $trial->trial_ends_at !== null && $trial->trial_ends_at->gt(now()->addDays(2)) ? $trial->trial_ends_at : null;
            $s->gateway_customer_id = Subscription::query()->where('gateway', $gateway)->whereNotNull('gateway_customer_id')->latest('id')->value('gateway_customer_id');
            $s->save();

            return $s;
        });

        return $this->gateways->get($gateway)->checkout(
            $subscription->load('planPrice.plan', 'coupon', 'tenant'),
            $owner,
            route('billing.return', $subscription->ulid),
            route('billing.return', [$subscription->ulid, 'result' => 'cancel']),
        );
    }

    /**
     * The provider says the subscription is running (or changed). Ends any other live one first, because a
     * restaurant has at most one.
     *
     * @param  array{status?: SubscriptionStatus, gateway_subscription_id?: string|null, gateway_customer_id?: string|null, current_period_starts_at?: CarbonInterface|null, current_period_ends_at?: CarbonInterface|null, trial_ends_at?: CarbonInterface|null, cancel_at_period_end?: bool, plan_price?: PlanPrice|null}  $attributes
     */
    public function sync(Subscription $subscription, array $attributes): Subscription
    {
        $before = $subscription->status;
        $price = $attributes['plan_price'] ?? null;
        unset($attributes['plan_price']);

        $this->within($subscription->tenant, function () use ($subscription, $attributes, $price): void {
            $next = $attributes['status'] ?? $subscription->status;
            if (in_array($next, [SubscriptionStatus::Trialing, SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)) {
                $this->endLive($subscription, SubscriptionStatus::Canceled);
            }
            if ($price !== null && $price->id !== $subscription->plan_price_id) {
                $this->applyPrice($subscription, $price);
            }
            if (in_array($next, [SubscriptionStatus::Canceled, SubscriptionStatus::Expired], true) && $subscription->ended_at === null) {
                $attributes['ended_at'] = now();
            }
            if ($next === SubscriptionStatus::Active) {
                $attributes['grace_ends_at'] = null;
                $attributes['failed_attempts'] = 0;
            }
            $subscription->forceFill($attributes)->save();
        });

        if ($before !== $subscription->status) {
            activity('billing')->performedOn($subscription)->event('subscription.status_changed')
                ->withProperties(['before' => $before->value, 'after' => $subscription->status->value, 'tenant' => $subscription->tenant?->slug])->log('Subscription '.$before->value.' → '.$subscription->status->value);
            if ($subscription->status === SubscriptionStatus::Active && $subscription->coupon !== null && $before === SubscriptionStatus::Incomplete) {
                PlatformCoupon::query()->whereKey($subscription->coupon->id)->increment('redeemed_count');
            }
            if (in_array($subscription->status, [SubscriptionStatus::Canceled, SubscriptionStatus::Expired], true) && $before !== SubscriptionStatus::Incomplete) {
                $this->notify($subscription, 'ended');
            }
        }
        $this->changed($subscription->tenant);

        return $subscription;
    }

    /** A paid charge: a paid invoice, its line, the payment and a receipt email. Safe to call twice. */
    public function recordPayment(Subscription $subscription, int $amountMinor, string $currency, string $reference, ?CarbonInterface $paidAt = null, ?CarbonInterface $periodStart = null, ?CarbonInterface $periodEnd = null, int $discountMinor = 0, int $taxMinor = 0): SubscriptionPayment
    {
        $existing = SubscriptionPayment::withoutTenancy()->where('gateway', $subscription->gateway)->where('gateway_reference', $reference)->first();
        if ($existing !== null) {
            return $existing;
        }

        $paidAt ??= now();
        $payment = $this->within($subscription->tenant, function () use ($subscription, $amountMinor, $currency, $reference, $paidAt, $periodStart, $periodEnd, $discountMinor, $taxMinor): SubscriptionPayment {
            $invoice = $this->invoice($subscription, $amountMinor, $currency, $paidAt, $periodStart, $periodEnd, $discountMinor, $taxMinor);

            $payment = new SubscriptionPayment(['subscription_id' => $subscription->id, 'invoice_id' => $invoice->id, 'gateway' => $subscription->gateway, 'gateway_reference' => $reference, 'currency_code' => $currency, 'amount_minor' => $amountMinor]);
            $payment->forceFill(['status' => PaymentStatus::Paid, 'paid_at' => $paidAt])->save();
            $payment->setRelation('invoice', $invoice);

            $subscription->forceFill(array_filter([
                'status' => SubscriptionStatus::Active,
                'current_period_starts_at' => $periodStart,
                'current_period_ends_at' => $periodEnd,
                'grace_ends_at' => null,
                'failed_attempts' => 0,
            ], fn ($v): bool => $v !== null) + ['grace_ends_at' => null])->save();

            return $payment;
        });

        activity('billing')->performedOn($payment)->event('payment.recorded')->withProperties(['amount_minor' => $amountMinor, 'currency' => $currency, 'reference' => $reference])->log('Payment recorded for '.$subscription->tenant?->name);
        $this->changed($subscription->tenant);
        $this->notify($subscription, 'receipt', [
            'amount' => (new Money($amountMinor, $currency))->format(),
            'number' => $payment->invoice->number ?? '',
            'next' => $subscription->current_period_ends_at?->toFormattedDateString() ?? '-',
            'invoice_url' => $payment->invoice !== null ? URL::signedRoute('billing.invoice', $payment->invoice->ulid) : null,
        ]);

        return $payment;
    }

    public function paymentFailed(Subscription $subscription, ?string $reason, ?int $amountMinor = null): void
    {
        $days = (int) $this->settings->get('billing.grace_days', '7');

        $this->within($subscription->tenant, fn () => $subscription->forceFill([
            'status' => SubscriptionStatus::PastDue,
            'failed_attempts' => $subscription->failed_attempts + 1,
            'grace_ends_at' => $subscription->grace_ends_at ?? now()->addDays($days),
        ])->save());

        activity('billing')->performedOn($subscription)->event('payment.failed')->withProperties(['reason' => $reason])->log('Payment failed for '.$subscription->tenant?->name);
        PlatformAlerts::send('payment_failed', __('Payment failed: :r', ['r' => (string) $subscription->tenant?->name]), (string) $reason, url('admin/subscriptions'), 'payments.view_any');
        $this->changed($subscription->tenant);
        $this->notify($subscription, 'payment_failed', [
            'amount' => (new Money($amountMinor ?? $subscription->amount_minor, $subscription->currency_code))->format(),
            'reason' => $reason,
            'grace' => $subscription->grace_ends_at?->toFormattedDateString(),
        ]);
    }

    /** The provider refunded money on a payment. $amountMinor is the new total refunded, or the amount of this refund when $add. */
    public function refunded(GatewayKey $gateway, string $reference, int $amountMinor, bool $add = false): void
    {
        $payment = SubscriptionPayment::withoutTenancy()->with(['subscription' => fn ($q) => $q->withoutGlobalScopes()])->where('gateway', $gateway)->where('gateway_reference', $reference)->first();
        if ($payment === null) {
            return;
        }

        $total = min($payment->amount_minor, $add ? $payment->refunded_minor + $amountMinor : $amountMinor);
        if ($total <= $payment->refunded_minor) {
            return;
        }

        $this->markRefunded($payment, $total);
    }

    /** Refund from the Billing page or the platform admin. The provider is asked first. */
    public function refund(SubscriptionPayment $payment, int $amountMinor, ?User $by = null): void
    {
        $left = $payment->amount_minor - $payment->refunded_minor;
        if ($amountMinor < 1 || $amountMinor > $left) {
            throw new BillingException(__('Refund between :min and :max.', ['min' => (new Money(1, $payment->currency_code))->format(), 'max' => (new Money($left, $payment->currency_code))->format()]));
        }

        if (in_array($payment->gateway, Gateways::SUPPORTED, true)) {
            $this->gateways->get($payment->gateway)->refund($payment, $amountMinor);
        }

        $this->markRefunded($payment, $payment->refunded_minor + $amountMinor);
        activity('billing')->causedBy($by)->performedOn($payment)->event('payment.refunded')->withProperties(['amount_minor' => $amountMinor])->log('Refunded '.(new Money($amountMinor, $payment->currency_code))->format());
    }

    /** Cancel now or at the end of the paid period. */
    public function cancel(Subscription $subscription, bool $atPeriodEnd = true, ?string $reason = null, ?User $by = null): void
    {
        $atPeriodEnd = $atPeriodEnd && $subscription->current_period_ends_at?->isFuture() === true;

        if ($this->onGateway($subscription)) {
            $this->gateways->get($subscription->gateway)->cancel($subscription, $atPeriodEnd);
        }

        $this->within($subscription->tenant, fn () => $subscription->forceFill($atPeriodEnd
            ? ['cancel_at_period_end' => true, 'canceled_at' => now(), 'cancel_reason' => $reason, 'pending_plan_price_id' => null]
            : ['status' => SubscriptionStatus::Canceled, 'cancel_at_period_end' => false, 'canceled_at' => now(), 'ended_at' => now(), 'cancel_reason' => $reason])->save());

        activity('billing')->causedBy($by)->performedOn($subscription)->event('subscription.canceled')->withProperties(['at_period_end' => $atPeriodEnd, 'reason' => $reason])->log($atPeriodEnd ? 'Cancelled at period end'.($subscription->current_period_ends_at ? ' ('.$subscription->current_period_ends_at->format('M j, Y').')' : '').($reason ? ': '.$reason : '') : 'Cancelled now'.($reason ? ': '.$reason : ''));
        $this->changed($subscription->tenant);
        $this->notify($subscription, 'canceled', ['ends' => $atPeriodEnd ? $subscription->current_period_ends_at?->toFormattedDateString() : null]);
    }

    public function resume(Subscription $subscription, ?User $by = null): void
    {
        if (! $subscription->cancel_at_period_end || ! $subscription->isLive()) {
            throw new BillingException(__('Only a plan that is set to end can be resumed.'));
        }

        if ($this->onGateway($subscription)) {
            $this->gateways->get($subscription->gateway)->resume($subscription);
        }

        $this->within($subscription->tenant, fn () => $subscription->forceFill(['cancel_at_period_end' => false, 'canceled_at' => null, 'cancel_reason' => null])->save());
        activity('billing')->causedBy($by)->performedOn($subscription)->event('subscription.resumed')->log('Resumed a subscription');
        $this->changed($subscription->tenant);
    }

    /**
     * Change plan or interval. Upgrades apply now (the provider prorates); downgrades wait for the end of
     * the paid period. Returns a URL when the payer has to approve the change at the provider.
     */
    public function swap(Subscription $subscription, PlanPrice $price, string $returnUrl, ?User $by = null, bool $charge = true): ?string
    {
        if ($price->id === $subscription->plan_price_id) {
            throw new BillingException(__('This is already the current plan. Choose a different one.'));
        }
        $fromPrice = $subscription->plan_price_id;
        $fromName = $subscription->planPrice?->plan?->name;
        $price->loadMissing('plan');
        if ($price->currency_code !== $subscription->currency_code && $this->onGateway($subscription)) {
            throw new BillingException(__('Choose a price in :currency, or cancel and subscribe again in the other currency.', ['currency' => $subscription->currency_code]));
        }

        $upgrade = self::monthly($price) >= self::monthly($subscription->planPrice) || $subscription->onTrial() || ! $this->onGateway($subscription);
        $url = null;

        if ($upgrade) {
            if ($this->onGateway($subscription)) {
                $url = $this->gateways->get($subscription->gateway)->swap($subscription, $price, $returnUrl, $charge);
            }
            if ($url === null) {
                $this->within($subscription->tenant, function () use ($subscription, $price): void {
                    $this->applyPrice($subscription, $price);
                    $subscription->pending_plan_price_id = null;
                    $subscription->save();
                });
            }
        } else {
            $this->within($subscription->tenant, fn () => $subscription->forceFill(['pending_plan_price_id' => $price->id])->save());
        }

        activity('billing')->causedBy($by)->performedOn($subscription)->event('subscription.swapped')->withProperties(['from' => $fromPrice, 'to' => $price->id, 'now' => $upgrade, 'charge' => $charge])
            ->log('Changed plan '.($fromName ?? '?').' → '.($price->plan->name ?? '?').' ('.match (true) {
                ! $upgrade => 'at period end',
                $subscription->onTrial() => 'no charge, trial',
                ! $this->onGateway($subscription) => 'no charge, '.$subscription->gateway->value,
                $url !== null => 'awaiting payer approval',
                $charge => 'prorated charge',
                default => 'no charge until renewal',
            }.')');
        $this->changed($subscription->tenant);
        if ($upgrade && $url === null) {
            $this->notify($subscription->refresh(), 'plan_changed', ['amount' => $price->amount()->format().' / '.$price->interval->value]);
        }

        return $url;
    }

    /** A complimentary plan (no payment) until a date, e.g. for partners. Ends any live subscription first. */
    public function giveComplimentary(Tenant $tenant, PlanPrice $price, CarbonInterface $until, string $reason, ?User $by = null): Subscription
    {
        $current = $this->current($tenant);
        if ($current?->isLive() && $this->onGateway($current)) {
            $this->gateways->get($current->gateway)->cancel($current, false);
        }

        $s = $this->within($tenant, function () use ($price, $until): Subscription {
            $this->endLive(null, SubscriptionStatus::Canceled);
            $s = $this->fresh($price, GatewayKey::Offline);
            $s->forceFill(['status' => SubscriptionStatus::Active, 'amount_minor' => 0, 'current_period_starts_at' => now(), 'current_period_ends_at' => $until])->save();

            return $s;
        });
        activity('billing')->causedBy($by)->performedOn($s)->event('subscription.complimentary')->withProperties(['tenant' => $tenant->slug, 'plan' => $price->plan->name ?? null, 'until' => $until->toDateString(), 'reason' => $reason])->log('Gave a complimentary plan to '.$tenant->name);
        $this->changed($tenant);

        return $s;
    }

    /** Attaches a coupon to the live subscription. Gateway subscriptions get it at the next checkout or renewal sync. */
    public function applyCoupon(Subscription $subscription, PlatformCoupon $coupon, ?User $by = null): void
    {
        if (! $coupon->usableFor($subscription->planPrice)) {
            throw new BillingException(__('That coupon does not apply to this plan or currency.'));
        }
        $this->within($subscription->tenant, fn () => $subscription->forceFill(['platform_coupon_id' => $coupon->id])->save());
        PlatformCoupon::query()->whereKey($coupon->id)->increment('redeemed_count');
        activity('billing')->causedBy($by)->performedOn($subscription)->event('subscription.coupon_applied')->withProperties(['coupon' => $coupon->code])->log('Applied coupon '.$coupon->code);
    }

    /** Pulls the gateway's state into the local row ("Sync from gateway"). */
    public function refreshFromGateway(Subscription $subscription, ?User $by = null): void
    {
        if (! $this->onGateway($subscription)) {
            throw new BillingException(__('This subscription is not on Stripe or PayPal.'));
        }
        $this->gateways->get($subscription->gateway)->refresh($subscription);
        activity('billing')->causedBy($by)->performedOn($subscription)->event('subscription.synced')->log('Synced a subscription from '.$subscription->gateway->name);
    }

    /** Applies a downgrade chosen earlier, at the start of the new period. */
    public function applyPending(Subscription $subscription): void
    {
        $price = $subscription->pendingPrice;
        if ($price === null) {
            return;
        }

        if ($this->onGateway($subscription)) {
            $this->gateways->get($subscription->gateway)->swap($subscription, $price, url('/'));
        }

        $this->within($subscription->tenant, function () use ($subscription, $price): void {
            $this->applyPrice($subscription, $price);
            $subscription->pending_plan_price_id = null;
            $subscription->save();
        });
        $this->changed($subscription->tenant);
    }

    public function extendTrial(Subscription $subscription, int $days, ?User $by = null): void
    {
        $from = $subscription->trial_ends_at !== null && $subscription->trial_ends_at->isFuture() ? $subscription->trial_ends_at : now()->toImmutable();
        $end = $from->addDays($days);

        $this->within($subscription->tenant, fn () => $subscription->forceFill(['status' => SubscriptionStatus::Trialing, 'trial_ends_at' => $end, 'current_period_ends_at' => $end, 'ended_at' => null, 'trial_reminded_at' => null])->save());
        activity('billing')->causedBy($by)->performedOn($subscription)->event('subscription.trial_extended')->withProperties(['days' => $days, 'from' => $from->toDateString(), 'to' => $end->toDateString()])
            ->log('Extended trial by '.$days.' '.($days === 1 ? 'day' : 'days').' ('.$from->format('M j').' → '.$end->format('M j, Y').')');
        $this->changed($subscription->tenant);
    }

    /** Offline (bank transfer) renewal recorded by finance staff. */
    public function markPaidOffline(Subscription $subscription, string $reference, ?User $by = null): SubscriptionPayment
    {
        $start = $subscription->current_period_ends_at?->isFuture() === true ? $subscription->current_period_ends_at : now()->toImmutable();
        $end = $subscription->interval === BillingInterval::Yearly ? $start->addYear() : ($subscription->interval === BillingInterval::Lifetime ? null : $start->addMonth());

        $payment = $this->recordPayment($subscription, $subscription->amount_minor, $subscription->currency_code, 'offline-'.$reference, now(), $start, $end);
        $this->within($subscription->tenant, fn () => $payment->forceFill(['offline_reference' => $reference, 'reviewed_by_id' => $by?->id, 'reviewed_at' => now()])->save());

        return $payment;
    }

    /** @param array<string, string|int|null> $data */
    public function notify(Subscription $subscription, string $event, array $data = []): void
    {
        $tenant = $subscription->tenant;
        $owner = $tenant?->owner;
        if ($tenant === null || $owner === null) {
            return;
        }

        $owner->notify(new BillingNotice($event, $tenant, $data + [
            'plan' => $subscription->plan->name ?? '',
            'date' => $subscription->trial_ends_at?->toFormattedDateString(),
        ]));
    }

    /** Monthly-equivalent price, for deciding upgrade or downgrade. */
    public static function monthly(?PlanPrice $price): float
    {
        if ($price === null) {
            return 0;
        }

        return match ($price->interval) {
            BillingInterval::Yearly => $price->amount_minor / 12,
            BillingInterval::Lifetime => $price->amount_minor / 36,
            default => (float) $price->amount_minor,
        };
    }

    public function onGateway(Subscription $subscription): bool
    {
        return in_array($subscription->gateway, Gateways::SUPPORTED, true) && $subscription->gateway_subscription_id !== null;
    }

    private function fresh(PlanPrice $price, GatewayKey $gateway): Subscription
    {
        $s = new Subscription(['plan_id' => $price->plan_id, 'plan_price_id' => $price->id, 'interval' => $price->interval, 'currency_code' => $price->currency_code, 'gateway' => $gateway]);
        $s->forceFill(['status' => SubscriptionStatus::Incomplete, 'amount_minor' => $price->amount_minor]);

        return $s;
    }

    private function applyPrice(Subscription $subscription, PlanPrice $price): void
    {
        $subscription->forceFill(['plan_id' => $price->plan_id, 'plan_price_id' => $price->id, 'interval' => $price->interval, 'currency_code' => $price->currency_code, 'amount_minor' => $price->amount_minor]);
        $subscription->unsetRelation('plan')->unsetRelation('planPrice');
    }

    /** Ends every live subscription of the current tenant except $keep. */
    private function endLive(?Subscription $keep, SubscriptionStatus $as): void
    {
        Subscription::query()
            ->whereIn('status', [SubscriptionStatus::Trialing, SubscriptionStatus::Active, SubscriptionStatus::PastDue])
            ->when($keep !== null, fn ($q) => $q->whereKeyNot($keep->id))
            ->update(['status' => $as, 'ended_at' => now(), 'cancel_at_period_end' => false]);
    }

    private function invoice(Subscription $subscription, int $totalMinor, string $currency, CarbonInterface $paidAt, ?CarbonInterface $start, ?CarbonInterface $end, int $discountMinor, int $taxMinor): Invoice
    {
        $tenant = $subscription->tenant;
        $extra = $tenant->getAttributes();
        // Australian customers: the price includes GST when that setting is on.
        if ($taxMinor === 0 && $tenant->country_code === 'AU' && $this->settings->get('billing.gst_au') === '1') {
            $rate = (int) $this->settings->get('billing.gst_rate', '10');
            $taxMinor = (int) round($totalMinor * $rate / (100 + $rate));
        }
        $subtotal = $totalMinor + $discountMinor - $taxMinor;
        $invoice = new Invoice([
            'subscription_id' => $subscription->id,
            'currency_code' => $currency,
            'subtotal_minor' => $subtotal,
            'discount_minor' => $discountMinor,
            'tax_minor' => $taxMinor,
            'total_minor' => $totalMinor,
            'billing_details' => [
                'name' => ($extra['billing_name'] ?? null) ?: $tenant->name,
                'email' => ($extra['billing_email'] ?? null) ?: $tenant->owner?->email,
                'address' => $extra['billing_address'] ?? null,
                'tax_id' => $extra['tax_id'] ?? null,
                'country' => $tenant->country_code,
            ],
            'issued_at' => $paidAt,
            'due_at' => $paidAt,
        ]);
        $invoice->forceFill(['number' => $this->nextNumber($paidAt), 'status' => InvoiceStatus::Paid, 'paid_at' => $paidAt])->save();

        $period = $start !== null && $end !== null ? ' ('.$start->toFormattedDateString().' – '.$end->toFormattedDateString().')' : '';
        $item = new InvoiceItem(['description' => ($subscription->plan->name ?? 'Plan').' · '.__(ucfirst($subscription->interval->value)).$period, 'quantity' => 1]);
        $item->forceFill(['invoice_id' => $invoice->id, 'unit_minor' => $subtotal, 'total_minor' => $subtotal])->save();

        return $invoice;
    }

    private function nextNumber(CarbonInterface $at): string
    {
        $prefix = ($this->settings->get('billing.invoice_prefix', 'INV') ?: 'INV').'-'.$at->format('Y').'-';
        $last = Invoice::withoutTenancy()->where('number', 'like', $prefix.'%')->lockForUpdate()->max('number');
        $next = max((int) substr((string) $last, strlen($prefix)) + 1, (int) $this->settings->get('billing.next_number', '0'));

        return $prefix.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    private function markRefunded(SubscriptionPayment $payment, int $total): void
    {
        $this->within($payment->subscription->tenant, fn () => $payment->forceFill([
            'refunded_minor' => $total,
            'refunded_at' => now(),
            'status' => $total >= $payment->amount_minor ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded,
        ])->save());

        $this->notify($payment->subscription, 'refunded', ['amount' => (new Money($total, $payment->currency_code))->format()]);
    }

    /**
     * Runs inside the restaurant (tenant-owned rows can only be written there) and a transaction.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function within(?Tenant $tenant, Closure $callback): mixed
    {
        if ($tenant === null) {
            throw new BillingException('Subscription without a restaurant.');
        }

        return $tenant->run(fn () => DB::transaction($callback));
    }

    /** Plan features may have changed. (Going live is checked by SubscriptionObserver.) */
    private function changed(?Tenant $tenant): void
    {
        if ($tenant === null) {
            return;
        }

        app(TenantPlan::class)->forget($tenant);
        app(TenantModules::class)->forget($tenant);
    }
}
