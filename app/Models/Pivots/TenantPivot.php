<?php

declare(strict_types=1);

namespace App\Models\Pivots;

use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** Stamps tenant_id on many-to-many rows from the parent, so the composite keys can verify both sides. */
class TenantPivot extends Pivot
{
    protected static function booted(): void
    {
        static::creating(function (self $pivot): void {
            if ($pivot->getAttribute('tenant_id') !== null) {
                return;
            }

            $tenantId = $pivot->pivotParent->getAttribute('tenant_id');

            if ($tenantId === null) {
                throw TenantContextMissing::for(static::class);
            }

            $pivot->setAttribute('tenant_id', $tenantId);
        });
    }
}
