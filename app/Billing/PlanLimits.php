<?php

declare(strict_types=1);

namespace App\Billing;

use App\Enums\UsageMetric;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\MenuItem;
use App\Models\Tenant;
use App\Support\Tenancy\TenantPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Hard plan limits: a new dish, branch or staff seat over the plan's cap is refused wherever it is
 * created (back office, import, API). Orders per month and storage are shown on the Billing page and
 * storage is enforced by MediaQuota; orders are never blocked.
 */
final class PlanLimits
{
    /** @var array<class-string<Model>, UsageMetric> */
    public const array MODELS = [
        MenuItem::class => UsageMetric::MenuItems,
        Branch::class => UsageMetric::Branches,
        Membership::class => UsageMetric::StaffSeats,
    ];

    public static function register(): void
    {
        foreach (self::MODELS as $model => $metric) {
            $model::creating(function () use ($metric): void {
                $tenant = tenant();
                if (! $tenant instanceof Tenant) {
                    return;
                }

                $plan = app(TenantPlan::class);
                if (! $plan->allows($tenant, $metric)) {
                    throw ValidationException::withMessages(['plan' => __('Your plan allows :n :what. Upgrade on the Billing page to add more.', [
                        'n' => $plan->limit($tenant, $metric),
                        'what' => $metric->label(),
                    ])]);
                }
            });
        }
    }
}
