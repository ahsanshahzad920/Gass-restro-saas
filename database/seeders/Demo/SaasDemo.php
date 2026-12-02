<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Tenants\CreateTenant;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Activity;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PlanPrice;
use App\Models\PlatformCoupon;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;

/**
 * Platform demo: 16 restaurants on Starter, Growth and Pro in USD and AUD, in every billing state
 * (trial, paying, yearly, past due, set to cancel, cancelled, expired), with up to 12 months of paid
 * invoices, one partial refund, a coupon, and platform staff for each role.
 * Only ever run through DemoSeeder (which refuses production).
 */
final class SaasDemo
{
    /** slug, name, country, currency, plan, interval, state, months of history, cuisine */
    private const array RESTAURANTS = [
        ['harbour-noodle-bar', 'Harbour Noodle Bar', 'AU', 'AUD', 'growth', 'monthly', 'active', 12, 'Noodles'],
        ['ember-and-oak', 'Ember & Oak', 'US', 'USD', 'pro', 'monthly', 'active', 12, 'Grill'],
        ['little-lagos-kitchen', 'Little Lagos Kitchen', 'AU', 'AUD', 'starter', 'monthly', 'active', 10, 'West African'],
        ['mesa-verde-tacos', 'Mesa Verde Tacos', 'US', 'USD', 'growth', 'yearly', 'active', 11, 'Mexican'],
        ['the-curry-leaf', 'The Curry Leaf', 'AU', 'AUD', 'pro', 'yearly', 'active', 8, 'South Indian'],
        ['brooklyn-slice', 'Brooklyn Slice', 'US', 'USD', 'starter', 'monthly', 'active', 9, 'Pizza'],
        ['pho-saigon-corner', 'Pho Saigon Corner', 'AU', 'AUD', 'growth', 'monthly', 'past_due', 7, 'Vietnamese'],
        ['olive-and-thyme', 'Olive & Thyme', 'US', 'USD', 'growth', 'monthly', 'cancel_at_end', 6, 'Mediterranean'],
        ['sakura-bento', 'Sakura Bento', 'AU', 'AUD', 'starter', 'monthly', 'active', 5, 'Japanese'],
        ['smokehouse-27', 'Smokehouse 27', 'US', 'USD', 'pro', 'monthly', 'active', 4, 'Barbecue'],
        ['green-bowl-co', 'Green Bowl Co', 'AU', 'AUD', 'starter', 'monthly', 'canceled', 5, 'Salads'],
        ['casa-paella', 'Casa Paella', 'US', 'USD', 'starter', 'monthly', 'expired', 3, 'Spanish'],
        ['nomad-shawarma', 'Nomad Shawarma', 'AU', 'AUD', 'growth', 'monthly', 'trialing', 0, 'Middle Eastern'],
        ['golden-dumpling', 'Golden Dumpling', 'US', 'USD', 'starter', 'monthly', 'trialing', 0, 'Chinese'],
        ['seoul-fried', 'Seoul Fried', 'AU', 'AUD', 'pro', 'monthly', 'active', 2, 'Korean'],
        ['bayside-brunch', 'Bayside Brunch', 'US', 'USD', 'growth', 'monthly', 'active', 1, 'Cafe'],
    ];

    public static function run(): void
    {
        foreach ([['admin@example.com', 'Platform Admin', User::SUPER_ADMIN], ['finance@example.com', 'Finance Demo', 'finance'], ['support@example.com', 'Support Demo', 'support'], ['content@example.com', 'Content Demo', 'content-editor'], ['auditor@example.com', 'Auditor Demo', 'auditor']] as [$email, $name, $role]) {
            $user = User::query()->where('email', $email)->first()
                ?? User::factory()->create(['email' => $email, 'name' => $name, 'password' => DemoSeeder::PASSWORD, 'email_verified_at' => now()]);
            $user->setPlatformRole($role);
        }

        $coupon = PlatformCoupon::query()->firstOrCreate(['code' => 'LAUNCH20'], [
            'name' => 'Launch offer', 'type' => 'percent', 'percent' => 20, 'duration' => 'repeating', 'duration_months' => 3, 'is_active' => true,
        ]);

        $seq = (int) substr((string) Invoice::withoutTenancy()->where('number', 'like', 'INV-%')->max('number'), -6);

        foreach (self::RESTAURANTS as $i => [$slug, $name, $country, $currency, $planKey, $interval, $state, $months, $cuisine]) {
            if (Tenant::query()->where('slug', $slug)->exists()) {
                continue;
            }

            $joined = CarbonImmutable::now()->subMonths(max($months, 0))->subDays(14 + $i)->setTime(10, 0);
            $owner = User::query()->where('email', $slug.'@example.com')->first()
                ?? User::factory()->create(['email' => $slug.'@example.com', 'name' => $name.' Owner', 'password' => DemoSeeder::PASSWORD, 'email_verified_at' => $joined]);
            $tenant = app(CreateTenant::class)->handle($owner, $name, $slug);
            $tenant->forceFill([
                'status' => in_array($state, ['expired', 'canceled'], true) ? TenantStatus::Suspended : TenantStatus::Active,
                'currency_code' => $currency, 'country_code' => $country, 'cuisine' => $cuisine,
                'timezone' => $country === 'AU' ? 'Australia/Sydney' : 'America/New_York',
                'is_demo' => true, 'show_on_landing' => $i < 6, 'featured_sort' => $i, 'created_at' => $joined,
            ])->save();
            self::backdateCreation($tenant);

            $price = PlanPrice::query()->with('plan')->whereHas('plan', fn ($q) => $q->where('key', $planKey))
                ->where('interval', $interval)->where('currency_code', $currency)->firstOrFail();

            $tenant->run(function () use ($tenant, $price, $state, $months, $joined, $coupon, $i, &$seq): void {
                self::billing($tenant, $price, (string) $state, (int) $months, $joined, $coupon, (int) $i, $seq);
            });
        }
    }

    /** Setup audit entries written while seeding (restaurant, first branch, …) get the restaurant's backdated creation time, so Activity matches the header. */
    public static function backdateCreation(Tenant $tenant): void
    {
        Activity::query()->where(fn ($q) => $q->where('tenant_id', $tenant->getKey())->orWhere(fn ($s) => $s->where('subject_type', $tenant->getMorphClass())->where('subject_id', $tenant->getKey())))
            ->whereIn('event', ['created', 'tenant.created'])->where('created_at', '>', $tenant->created_at)->update(['created_at' => $tenant->created_at, 'updated_at' => $tenant->created_at]);
    }

    /** Adds the paid renewals of every active demo subscription up to today, so the revenue charts reach the current month. */
    public static function topUpRenewals(): void
    {
        $seq = (int) substr((string) Invoice::withoutTenancy()->where('number', 'like', 'INV-%')->max('number'), -6);
        Tenant::query()->where('is_demo', true)->each(function (Tenant $tenant) use (&$seq): void {
            $tenant->run(function () use ($tenant, &$seq): void {
                Subscription::query()->where('status', SubscriptionStatus::Active)->each(function (Subscription $sub) use ($tenant, &$seq): void {
                    self::renew($tenant, $sub, $seq);
                });
            });
        });
    }

    /** Charges each period of an active subscription that ended before now and moves it to the next period. */
    private static function renew(Tenant $tenant, Subscription $sub, int &$seq): void
    {
        $tenant->loadMissing('owner');
        $sub->loadMissing('plan');
        $yearly = $sub->interval->value === 'yearly';
        while ($sub->status === SubscriptionStatus::Active && ! $sub->cancel_at_period_end && $sub->current_period_ends_at !== null && $sub->current_period_ends_at->isPast()) {
            $start = CarbonImmutable::parse($sub->current_period_ends_at);
            $end = $yearly ? $start->addYear() : $start->addMonthNoOverflow();
            $seq++;
            $invoice = new Invoice(['subscription_id' => $sub->id, 'currency_code' => $sub->currency_code, 'subtotal_minor' => $sub->amount_minor, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => $sub->amount_minor,
                'billing_details' => ['name' => $tenant->name, 'email' => $tenant->owner?->email, 'country' => $tenant->country_code], 'issued_at' => $start, 'due_at' => $start]);
            $invoice->forceFill(['number' => 'INV-'.$start->format('Y').'-'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT), 'status' => InvoiceStatus::Paid, 'paid_at' => $start, 'created_at' => $start])->save();
            (new InvoiceItem(['description' => ($sub->plan->name ?? 'Plan').' · '.ucfirst($sub->interval->value).' ('.$start->toFormattedDateString().' – '.$end->toFormattedDateString().')', 'quantity' => 1]))
                ->forceFill(['invoice_id' => $invoice->id, 'unit_minor' => $sub->amount_minor, 'total_minor' => $sub->amount_minor])->save();
            (new SubscriptionPayment(['subscription_id' => $sub->id, 'invoice_id' => $invoice->id, 'gateway' => $sub->gateway, 'gateway_reference' => 'demo_pay_'.$sub->id.'_'.$start->format('Ym'), 'currency_code' => $sub->currency_code, 'amount_minor' => $sub->amount_minor]))
                ->forceFill(['status' => PaymentStatus::Paid, 'refunded_minor' => 0, 'paid_at' => $start, 'created_at' => $start])->save();
            $sub->forceFill(['current_period_starts_at' => $start, 'current_period_ends_at' => $end])->save();
        }
    }

    private static function billing(Tenant $tenant, PlanPrice $price, string $state, int $months, CarbonImmutable $joined, PlatformCoupon $coupon, int $i, int &$seq): void
    {
        $trialEnd = $joined->addDays(14);
        $paidFrom = $trialEnd;
        $periods = $state === 'trialing' ? 0 : ($price->interval->value === 'yearly' ? 1 : $months);
        $periodEnd = $price->interval->value === 'yearly' ? $paidFrom->addYear() : $paidFrom->addMonthsNoOverflow($periods);
        $gateway = $i % 3 === 2 ? 'paypal' : 'stripe';

        $sub = new Subscription(['plan_id' => $price->plan_id, 'plan_price_id' => $price->id, 'interval' => $price->interval, 'currency_code' => $price->currency_code, 'gateway' => $state === 'trialing' ? 'offline' : $gateway]);
        $sub->forceFill([
            'status' => match ($state) {
                'trialing' => SubscriptionStatus::Trialing,
                'past_due' => SubscriptionStatus::PastDue,
                'canceled' => SubscriptionStatus::Canceled,
                'expired' => SubscriptionStatus::Expired,
                default => SubscriptionStatus::Active,
            },
            'amount_minor' => $price->amount_minor,
            'platform_coupon_id' => $i === 3 ? $coupon->id : null,
            'gateway_customer_id' => $state === 'trialing' ? null : 'demo_cus_'.$i,
            'gateway_subscription_id' => $state === 'trialing' ? null : 'demo_sub_'.$i,
            'trial_ends_at' => $state === 'trialing' ? now()->addDays(4 + $i % 9) : $trialEnd,
            'current_period_starts_at' => $state === 'trialing' ? $joined : $periodEnd->sub($price->interval->value === 'yearly' ? '1 year' : '1 month'),
            'current_period_ends_at' => $state === 'trialing' ? now()->addDays(4 + $i % 9) : $periodEnd,
            'cancel_at_period_end' => $state === 'cancel_at_end',
            'canceled_at' => in_array($state, ['cancel_at_end', 'canceled'], true) ? now()->subDays(6) : null,
            'cancel_reason' => $state === 'canceled' ? 'Closed the shop for renovation' : null,
            'ended_at' => in_array($state, ['canceled', 'expired'], true) ? $periodEnd : null,
            'grace_ends_at' => $state === 'past_due' ? now()->addDays(4) : null,
            'failed_attempts' => $state === 'past_due' ? 2 : 0,
            'created_at' => $joined,
        ])->save();

        for ($p = 0; $p < $periods; $p++) {
            $start = $price->interval->value === 'yearly' ? $paidFrom : $paidFrom->addMonthsNoOverflow($p);
            $end = $price->interval->value === 'yearly' ? $start->addYear() : $start->addMonthNoOverflow();
            if ($start->isFuture()) {
                break;
            }
            $discount = $i === 3 && $p === 0 ? (int) round($price->amount_minor * 0.2) : 0;
            $total = $price->amount_minor - $discount;
            $seq++;

            $invoice = new Invoice(['subscription_id' => $sub->id, 'currency_code' => $price->currency_code, 'subtotal_minor' => $price->amount_minor, 'discount_minor' => $discount, 'tax_minor' => 0, 'total_minor' => $total,
                'billing_details' => ['name' => $tenant->name, 'email' => $tenant->owner?->email, 'country' => $tenant->country_code], 'issued_at' => $start, 'due_at' => $start]);
            $invoice->forceFill(['number' => 'INV-'.$start->format('Y').'-'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT), 'status' => InvoiceStatus::Paid, 'paid_at' => $start, 'created_at' => $start])->save();
            (new InvoiceItem(['description' => $price->plan->name.' · '.ucfirst($price->interval->value).' ('.$start->toFormattedDateString().' – '.$end->toFormattedDateString().')', 'quantity' => 1]))
                ->forceFill(['invoice_id' => $invoice->id, 'unit_minor' => $price->amount_minor, 'total_minor' => $price->amount_minor])->save();

            $refunded = $i === 1 && $p === 2 ? (int) round($total / 2) : 0;
            (new SubscriptionPayment(['subscription_id' => $sub->id, 'invoice_id' => $invoice->id, 'gateway' => $sub->gateway, 'gateway_reference' => 'demo_pay_'.$i.'_'.$p, 'currency_code' => $price->currency_code, 'amount_minor' => $total]))
                ->forceFill(['status' => $refunded > 0 ? PaymentStatus::PartiallyRefunded : PaymentStatus::Paid, 'refunded_minor' => $refunded, 'refunded_at' => $refunded > 0 ? $start->addDays(3) : null, 'paid_at' => $start, 'created_at' => $start])->save();
        }

        self::renew($tenant, $sub, $seq);

        if ($state === 'past_due') {
            (new SubscriptionPayment(['subscription_id' => $sub->id, 'gateway' => $sub->gateway, 'gateway_reference' => 'demo_fail_'.$i, 'currency_code' => $price->currency_code, 'amount_minor' => $price->amount_minor, 'failure_reason' => 'Card declined']))
                ->forceFill(['status' => PaymentStatus::Failed, 'created_at' => now()->subDays(3)])->save();
        }
    }
}
