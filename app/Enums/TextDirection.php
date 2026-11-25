<?php

declare(strict_types=1);

namespace App\Enums;

enum TextDirection: string
{
    case LeftToRight = 'ltr';
    case RightToLeft = 'rtl';
}
