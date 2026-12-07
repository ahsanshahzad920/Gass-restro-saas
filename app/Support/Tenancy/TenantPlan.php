<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Enums\MembershipStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UsageMetric;
use App\Models\AiEvent;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Support\Media\MediaQuota;
use Illuminate\Database\Eloquent\Builder;

/**
 * The plan a restaurant is paying for or trialling right now, if any, and what it allows.
 * Modules are switched by plan features (TenantModules); counts are capped by plan limits here.
 * Past-due subscriptions keep their plan during the grace period.
 */
final class TenantPlan
{
    /** @var array<int, Plan|null> */
    private array $cache = [];

    public function current(Tenant $tenant): ?Plan
    {
        if (array_key_exists($tenant->id, $this->cache)) {
            return $this->cache[$tenant->id];
        }

        $plan = Subscription::withoutTenancy()
            ->with('plan')
            ->where('tenant_id', $tenant->id)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $active) => $active
                    ->where('status', SubscriptionStatus::Active)
                    ->where(fn (Builder $period) => $period->whereNull('current_period_ends_at')->orWhere('current_period_ends_at', '>', now()->subDays(3))))
                ->orWhere(fn (Builder $grace) => $grace
                    ->where('status', SubscriptionStatus::PastDue)
                    ->where(fn (Builder $period) => $period->whereNull('grace_ends_at')->orWhere('grace_ends_at', '>', now())))
                ->orWhere(fn (Builder $trial) => $trial
                    ->where('status', SubscriptionStatus::Trialing)
                    ->where('trial_ends_at', '>', now())))
            ->latest('id')
            ->first()
            ?->plan;

        return $this->cache[$tenant->id] = $plan ?? $this->fallback($tenant);
    }

    /**
     * A restaurant that never had a subscription (created by hand or before billing existed) runs on the
     * configured fallback plan (DINEIN_FALLBACK_PLAN, a plan key) instead of having every module off.
     * Expired or cancelled subscriptions do not fall back: they stay without a plan.
     */
    private function fallback(Tenant $tenant): ?Plan
    {
        $key = config('dinein.fallback_plan');
        if (! is_string($key) || $key === '' || Subscription::withoutTenancy()->where('tenant_id', $tenant->id)->exists()) {
            return null;
        }

        return Plan::query()->where('key', $key)->first();
    }

    /** Whether a plan grants a feature; a plan with the "*" feature grants every module (complimentary / demo). */
    public static function grants(?Plan $plan, ?string $feature): bool
    {
        $features = $plan->features ?? [];

        return $feature !== null && ((($features[$feature] ?? false) === true) || (($features['*'] ?? false) === true));
    }

    public function forget(?Tenant $tenant = null): void
    {
        if ($tenant === null) {
            $this->cache = [];
        } else {
            unset($this->cache[$tenant->id]);
        }
    }

    public function feature(Tenant $tenant, string $feature): bool
    {
        return self::grants($this->current($tenant), $feature);
    }

    /** The cap for a metric; null means unlimited (also when there is no plan: modules are off then anyway). */
    public function limit(Tenant $tenant, UsageMetric $metric): ?int
    {
        $limits = $this->current($tenant)->limits ?? [];
        $value = $limits[$metric->value] ?? null;

        return $value === null || $value === '' ? null : (int) $value;
    }

    public function usage(Tenant $tenant, UsageMetric $metric): int
    {
        return match ($metric) {
            UsageMetric::MenuItems => MenuItem::withoutTenancy()->where('tenant_id', $tenant->id)->count(),
            UsageMetric::OrdersPerMonth => Order::withoutTenancy()->where('tenant_id', $tenant->id)->where('created_at', '>=', now()->startOfMonth())->count(),
            UsageMetric::StaffSeats => Membership::withoutTenancy()->where('tenant_id', $tenant->id)->where('status', MembershipStatus::Active)->count(),
            UsageMetric::Branches => Branch::withoutTenancy()->where('tenant_id', $tenant->id)->count(),
            UsageMetric::StorageMb => (int) ceil(app(MediaQuota::class)->usedBytes($tenant->id) / 1048576),
            UsageMetric::AiMessagesPerMonth => AiEvent::withoutTenancy()->where('tenant_id', $tenant->id)->where('type', 'message')->where('created_at', '>=', now()->startOfMonth())->count(),
        };
    }

    public function allows(Tenant $tenant, UsageMetric $metric, int $adding = 1): bool
    {
        $limit = $this->limit($tenant, $metric);

        return $limit === null || $this->usage($tenant, $metric) + $adding <= $limit;
    }
}
