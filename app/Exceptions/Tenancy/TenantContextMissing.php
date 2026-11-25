<?php

declare(strict_types=1);

namespace App\Exceptions\Tenancy;

use LogicException;

final class TenantContextMissing extends LogicException
{
    /** @param class-string $model */
    public static function for(string $model): self
    {
        return new self("[{$model}] was used without an active tenant. Initialise tenancy, or call withoutTenancy() if this is deliberate platform-level access.");
    }
}
