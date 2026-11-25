<?php

declare(strict_types=1);

namespace App\Observers;

use App\Actions\Tenants\EvaluateGoLive;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

final readonly class SubscriptionObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private EvaluateGoLive $evaluate) {}

    public function saved(Subscription $subscription): void
    {
        $tenant = Tenant::query()->find($subscription->tenant_id);

        if ($tenant !== null) {
            $this->evaluate->handle($tenant);
        }
    }
}
