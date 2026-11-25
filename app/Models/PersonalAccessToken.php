<?php

declare(strict_types=1);

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as BaseToken;

/**
 * A customer token works only on its own restaurant, a platform token only on the central domain.
 *
 * @property int|null $tenant_id
 */
class PersonalAccessToken extends BaseToken
{
    protected static function booted(): void
    {
        static::creating(function (self $token): void {
            $token->tenant_id = $token->tokenable_type === (new Customer)->getMorphClass()
                ? tenant()?->getTenantKey()
                : null;
        });
    }

    /** @param string $token */
    public static function findToken($token): ?static
    {
        $found = parent::findToken($token);

        // Checked before the owner is loaded, so another tenant's customer is never touched.
        return $found instanceof static && (int) $found->tenant_id === (int) tenant()?->getTenantKey() ? $found : null;
    }
}
