<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Support\Settings\PlatformSettings;
use App\Support\Tenancy\TenantPlan;

/**
 * Puts a restaurant live once its owner's email is verified and it has a plan or a running trial.
 * With manual approval on, it goes to review instead.
 */
final readonly class EvaluateGoLive
{
    public function __construct(private ChangeTenantStatus $status, private PlatformSettings $settings, private TenantPlan $plan) {}

    public function handle(Tenant $tenant): Tenant
    {
        $tenant = Tenant::query()->with('owner')->findOrFail($tenant->id);

        if ($tenant->status !== TenantStatus::Pending || $tenant->owner?->hasVerifiedEmail() !== true || $this->plan->current($tenant) === null) {
            return $tenant;
        }

        return $this->status->handle(
            $tenant,
            $this->settings->requiresRestaurantApproval() ? TenantStatus::PendingReview : TenantStatus::Active,
        );
    }
}
