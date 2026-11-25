<?php

declare(strict_types=1);

namespace App\Enums;

enum DomainSslStatus: string
{
    case Pending = 'pending';
    case Issued = 'issued';
    case Failed = 'failed';
}
