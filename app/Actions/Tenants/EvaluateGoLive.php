<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Support\Settings\PlatformSettings;
use Illuminate\Database\Eloquent\Builder;

/**
 * Puts a restaurant live once its owner's email is verified and it has a plan or a running trial.
 * With manual approval on, it goes to review instead.
 */
final readonly class EvaluateGoLive
{
    public function __construct(private ChangeTenantStatus $status, private PlatformSettings $settings) {}

    public function handle(Tenant $tenant): Tenant
    {
        $tenant = Tenant::query()->with('owner')->findOrFail($tenant->id);

        if ($tenant->status !== TenantStatus::Pending || $tenant->owner?->hasVerifiedEmail() !== true || ! $this->hasRunningPlan($tenant)) {
            return $tenant;
        }

        return $this->status->handle(
            $tenant,
            $this->settings->requiresRestaurantApproval() ? TenantStatus::PendingReview : TenantStatus::Active,
        );
    }

    private function hasRunningPlan(Tenant $tenant): bool
    {
        return Subscription::withoutTenancy()
            ->where('tenant_id', $tenant->id)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $active) => $active
                    ->where('status', SubscriptionStatus::Active)
                    ->where(fn (Builder $period) => $period->whereNull('current_period_ends_at')->orWhere('current_period_ends_at', '>', now())))
                ->orWhere(fn (Builder $trial) => $trial
                    ->where('status', SubscriptionStatus::Trialing)
                    ->where('trial_ends_at', '>', now())))
            ->exists();
    }
}
