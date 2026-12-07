<?php

declare(strict_types=1);

namespace App\Enums;

/** Stated: the customer said it. Inferred: guessed from orders; only ever offered as a suggestion. */
enum PreferenceSource: string
{
    case Stated = 'stated';
    case Inferred = 'inferred';
}
