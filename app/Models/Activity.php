<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Audit\AuditScope;
use App\Support\Tenancy\Impersonation;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity as BaseActivity;

/**
 * Records which restaurant an action happened in, and the admin behind it when impersonating.
 *
 * @property int|null $tenant_id
 * @property int|null $impersonator_id
 */
class Activity extends BaseActivity
{
    public $guarded = ['id', 'tenant_id', 'impersonator_id'];

    protected static function booted(): void
    {
        static::creating(function (self $activity): void {
            if (! app()->runningInConsole()) {
                $activity->setAttribute('ip', request()->ip());
                $activity->setAttribute('user_agent', mb_substr((string) request()->userAgent(), 0, 255) ?: null);
            }
            $activity->tenant_id ??= tenant()?->getTenantKey();
            // Platform actions run in central context: take the restaurant from the subject (subscription, payment, invoice, tenant).
            if ($activity->tenant_id === null && $activity->relationLoaded('subject') && ($subject = $activity->getRelation('subject')) instanceof Model) {
                $activity->tenant_id = $subject instanceof Tenant ? $subject->getKey() : ($subject->getAttributes()['tenant_id'] ?? null);
            }
            $activity->impersonator_id ??= app(Impersonation::class)->adminId();
        });
        static::created(fn (self $activity) => AuditScope::saw($activity));
    }
}
