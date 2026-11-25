<?php

declare(strict_types=1);

namespace App\Exceptions\Tenancy;

use LogicException;

final class CrossTenantWrite extends LogicException
{
    /** @param class-string $model */
    public static function for(string $model): self
    {
        return new self("Refused to write [{$model}] for a different tenant than the active one.");
    }
}
