<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderChannel: string
{
    case Website = 'website';
    case TableQr = 'table_qr';
    case Pos = 'pos';
    case Api = 'api';
}
