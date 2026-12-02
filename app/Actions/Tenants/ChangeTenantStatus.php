<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Enums\TenantStatus;
use App\Exceptions\Tenancy\InvalidTenantTransition;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\RestaurantAwaitingReview;
use App\Notifications\RestaurantStatusChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** The only place a restaurant changes status, so every change is checked, logged and announced. */
final class ChangeTenantStatus
{
    public function handle(Tenant $tenant, TenantStatus $next, ?User $by = null, ?string $reason = null): Tenant
    {
        $tenant = DB::transaction(function () use ($tenant, $next, $by, $reason): Tenant {
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $previous = $locked->status;

            if (! $previous->canBecome($next)) {
                throw InvalidTenantTransition::between($previous, $next);
            }

            $locked->forceFill(['status' => $next] + match ($next) {
                TenantStatus::Active => [
                    'approved_at' => $locked->approved_at ?? now(),
                    'went_live_at' => $locked->went_live_at ?? now(),
                    'rejected_at' => null, 'rejection_reason' => null, 'suspended_at' => null, 'suspension_reason' => null,
                ],
                TenantStatus::PendingReview => ['submitted_at' => now(), 'rejected_at' => null],
                TenantStatus::Rejected => ['rejected_at' => now(), 'rejection_reason' => $reason],
                TenantStatus::Suspended => ['suspended_at' => now(), 'suspension_reason' => $reason],
                default => [],
            })->save();

            $log = activity('restaurants')->performedOn($locked)->event("restaurant.{$next->value}")
                ->withProperties(array_filter(['from' => $previous->value, 'to' => $next->value, 'reason' => $reason]));

            if ($by !== null) {
                $log->causedBy($by);
            }

            $log->tap(function ($activity) use ($locked): void {
                $activity->tenant_id = $locked->id;
            })->log(match ($next) {
                TenantStatus::Suspended => 'Suspended'.($reason ? ': '.$reason : ''),
                TenantStatus::Rejected => 'Rejected'.($reason ? ': '.$reason : ''),
                TenantStatus::Active => $previous === TenantStatus::Suspended ? 'Reactivated' : 'Approved',
                default => "Status changed from {$previous->value} to {$next->value}",
            });

            return $locked;
        });

        DB::afterCommit(function () use ($tenant, $next, $reason): void {
            if ($next === TenantStatus::PendingReview) {
                Notification::send(User::superAdmins()->get(), new RestaurantAwaitingReview($tenant));
            }

            $tenant->owner?->notify(new RestaurantStatusChanged($tenant, $next, $reason));
        });

        return $tenant;
    }
}
