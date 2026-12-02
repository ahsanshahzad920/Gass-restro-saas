<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Tenants\ChangeTenantStatus;
use App\Billing\Gateways;
use App\Billing\SubscriptionService;
use App\Enums\PaymentGateway as GatewayKey;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Signup;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Notifications\BillingNotice;
use App\Support\Platform\PlatformAlerts;
use App\Support\Settings\PlatformSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Time-based subscription changes that no provider tells us about:
 * trial reminders and ends, grace periods after failed payments, cancellations and downgrades due
 * at period end, expired offline plans, stale checkouts and abandoned signups.
 */
#[Signature('billing:lifecycle')]
#[Description('Apply trial ends, grace periods, period-end cancellations and downgrades, and clean abandoned checkouts')]
final class BillingLifecycle extends Command
{
    public function handle(SubscriptionService $service, Gateways $gateways): int
    {
        $count = fn (string $what, int $n) => $n > 0 ? $this->components->info("{$what}: {$n}") : null;
        $q = fn () => Subscription::withoutTenancy()->with(['tenant.owner', 'plan', 'planPrice.plan', 'pendingPrice.plan', 'coupon']);

        // 1. Trial ends in 3 days or less: remind once.
        $n = 0;
        foreach ($q()->where('status', SubscriptionStatus::Trialing)->whereNull('trial_reminded_at')->whereBetween('trial_ends_at', [now(), now()->addDays(3)])->get() as $s) {
            $service->notify($s, 'trial_ending');
            $s->tenant->run(fn () => $s->forceFill(['trial_reminded_at' => now()])->save());
            $n++;
        }
        $count('Trial reminders', $n);

        // 1a. Trials ending today ring the platform bell once.
        foreach ($q()->where('status', SubscriptionStatus::Trialing)->whereBetween('trial_ends_at', [now(), now()->endOfDay()])->get() as $s) {
            if (Cache::add('trial-today:'.$s->id, true, now()->addDays(2))) {
                PlatformAlerts::send('trial', __('Trial ends today: :r', ['r' => (string) $s->tenant?->name]), (string) $s->plan?->name, url('admin/tenants'), 'tenants.view_any');
            }
        }

        // 1b. Trial ends within a day: one more reminder.
        foreach ($q()->where('status', SubscriptionStatus::Trialing)->whereBetween('trial_ends_at', [now(), now()->addDay()])->get() as $s) {
            if (Cache::add('trial-1d:'.$s->id, true, now()->addDays(3))) {
                $service->notify($s, 'trial_ending', ['days' => '1']);
            }
        }

        // 2. Trials that ended without payment.
        $n = 0;
        foreach ($q()->where('status', SubscriptionStatus::Trialing)->where('gateway', GatewayKey::Offline)->where('trial_ends_at', '<=', now())->get() as $s) {
            $service->sync($s, ['status' => SubscriptionStatus::Expired]);
            $service->notify($s, 'trial_ended');
            $n++;
        }
        $count('Trials ended', $n);

        // 3. Grace period after failed payments is over.
        $n = 0;
        foreach ($q()->where('status', SubscriptionStatus::PastDue)->where('grace_ends_at', '<=', now())->get() as $s) {
            $this->attempt(fn () => $s->gateway_subscription_id !== null && in_array($s->gateway, Gateways::SUPPORTED, true) ? $gateways->get($s->gateway)->cancel($s, false) : null);
            $service->sync($s, ['status' => SubscriptionStatus::Expired]);
            if (app(PlatformSettings::class)->get('billing.after_grace') === 'suspend' && $s->tenant?->status === TenantStatus::Active) {
                $this->attempt(fn () => app(ChangeTenantStatus::class)->handle($s->tenant, TenantStatus::Suspended, null, __('Unpaid subscription')));
            }
            $n++;
        }
        $count('Grace periods over', $n);

        // 4. Period over: cancellations, downgrades and offline plans that were not renewed.
        $n = 0;
        foreach ($q()->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Trialing])->where('current_period_ends_at', '<=', now())->get() as $s) {
            if ($s->cancel_at_period_end) {
                // Stripe ends these itself (customer.subscription.deleted); PayPal was only suspended.
                $this->attempt(fn () => $s->gateway === GatewayKey::PayPal && $s->gateway_subscription_id !== null ? $gateways->get($s->gateway)->cancel($s, false) : null);
                $service->sync($s, ['status' => SubscriptionStatus::Canceled]);
            } elseif ($s->pending_plan_price_id !== null) {
                $this->attempt(fn () => $service->applyPending($s));
            } elseif ($s->gateway === GatewayKey::Offline && $s->status === SubscriptionStatus::Active && $s->current_period_ends_at?->lt(now()->subDays(3)) === true) {
                $service->sync($s, ['status' => SubscriptionStatus::Expired]);
            } else {
                continue;
            }
            $n++;
        }
        $count('Period-end changes', $n);

        // 5. Checkouts nobody finished within a day.
        $n = Subscription::withoutTenancy()->where('status', SubscriptionStatus::Incomplete)->where('created_at', '<', now()->subDay())
            ->update(['status' => SubscriptionStatus::Expired, 'ended_at' => now()]);
        $count('Stale checkouts expired', $n);

        // 6. Abandoned signups: one reminder after 2 hours, marked abandoned after 7 days, deleted after 90.
        $n = 0;
        foreach (Signup::query()->whereIn('status', ['started', 'checkout'])->whereNull('reminded_at')->where('updated_at', '<', now()->subHours(2))->where('updated_at', '>', now()->subDays(7))->get() as $signup) {
            Notification::route('mail', $signup->email)->notify(new BillingNotice('abandoned', $signup->tenant, ['restaurant' => $signup->restaurant, 'signup' => $signup->ulid]));
            $signup->forceFill(['reminded_at' => now()])->save();
            $n++;
        }
        $count('Abandoned signup reminders', $n);
        Signup::query()->whereIn('status', ['started', 'checkout'])->where('updated_at', '<', now()->subDays(7))->update(['status' => 'abandoned']);
        Signup::query()->where('status', 'abandoned')->where('updated_at', '<', now()->subDays(90))->delete();

        // 7. Never-paid trials that ended long ago are deleted (restorable for 30 days, then purged).
        $days = (int) app(PlatformSettings::class)->get('billing.delete_inactive_trial_days', '0');
        if ($days >= 14) {
            $n = 0;
            $paid = SubscriptionPayment::withoutTenancy()->where('status', 'paid')->distinct()->pluck('tenant_id')->all();
            $stale = Subscription::withoutTenancy()->where('status', SubscriptionStatus::Expired)->where('gateway', GatewayKey::Offline)->where('trial_ends_at', '<', now()->subDays($days))->pluck('tenant_id')->unique()->all();
            foreach (Tenant::query()->whereIn('id', array_diff($stale, $paid))->where('is_demo', false)->whereDoesntHave('liveSubscription')->get() as $tenant) {
                if (! $tenant instanceof Tenant) {
                    continue;
                }
                $tenant->delete();
                activity('platform')->performedOn($tenant)->event('tenant.deleted')->log('Deleted never-paid trial restaurant '.$tenant->name.' (restorable for 30 days)');
                $n++;
            }
            $count('Never-paid trials deleted', $n);
        }

        Cache::put('billing:lifecycle:ran', now()->toIso8601String(), now()->addDays(7));

        return self::SUCCESS;
    }

    private function attempt(callable $call): void
    {
        try {
            $call();
        } catch (Throwable $e) {
            report($e);
            $this->components->warn($e->getMessage());
        }
    }
}
