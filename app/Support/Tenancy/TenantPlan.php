<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;

/** The plan a restaurant is paying for or trialling right now, if any. */
final class TenantPlan
{
    public function current(Tenant $tenant): ?Plan
    {
        return Subscription::withoutTenancy()
            ->with('plan')
            ->where('tenant_id', $tenant->id)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $active) => $active
                    ->where('status', SubscriptionStatus::Active)
                    ->where(fn (Builder $period) => $period->whereNull('current_period_ends_at')->orWhere('current_period_ends_at', '>', now())))
                ->orWhere(fn (Builder $trial) => $trial
                    ->where('status', SubscriptionStatus::Trialing)
                    ->where('trial_ends_at', '>', now())))
            ->first()
            ?->plan;
    }
}
