<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Support\Modules\TenantModules;

/**
 * Any change to a plan, subscription or module choice drops the per-request plan and module caches,
 * so a restaurant never keeps a stale "no plan" (403s) after it is created, subscribed or upgraded.
 */
trait ForgetsTenantPlan
{
    protected static function bootForgetsTenantPlan(): void
    {
        $forget = static function (): void {
            app(TenantPlan::class)->forget();
            app(TenantModules::class)->forget();
        };

        static::saved($forget);
        static::deleted($forget);
    }
}
