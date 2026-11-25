<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\Impersonation;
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
            $activity->tenant_id ??= tenant()?->getTenantKey();
            $activity->impersonator_id ??= app(Impersonation::class)->adminId();
        });
    }
}
