<?php

declare(strict_types=1);

namespace App\Enums;

enum DomainDnsStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Failed = 'failed';
}
