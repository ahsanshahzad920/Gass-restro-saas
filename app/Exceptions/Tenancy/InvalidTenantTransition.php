<?php

declare(strict_types=1);

namespace App\Exceptions\Tenancy;

use App\Enums\TenantStatus;
use DomainException;

final class InvalidTenantTransition extends DomainException
{
    public static function between(TenantStatus $from, TenantStatus $to): self
    {
        return new self("A restaurant cannot go from [{$from->value}] to [{$to->value}].");
    }
}
