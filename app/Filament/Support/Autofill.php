<?php

declare(strict_types=1);

namespace App\Filament\Support;

/** Input attributes that stop browser password managers (Chrome, 1Password, LastPass, Bitwarden, Dashlane) filling credential fields. */
final class Autofill
{
    /** @var array<string, string> */
    public const array IGNORE = ['data-1p-ignore' => 'true', 'data-lpignore' => 'true', 'data-bwignore' => 'true', 'data-form-type' => 'other', 'spellcheck' => 'false'];
}
