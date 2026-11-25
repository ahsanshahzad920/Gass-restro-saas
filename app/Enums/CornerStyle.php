<?php

declare(strict_types=1);

namespace App\Enums;

enum CornerStyle: string
{
    case Square = 'square';
    case Soft = 'soft';
    case Round = 'round';

    /** @return array{control: string, card: string} */
    public function radii(): array
    {
        return match ($this) {
            self::Square => ['control' => '0.125rem', 'card' => '0.25rem'],
            self::Soft => ['control' => '0.75rem', 'card' => '1.25rem'],
            self::Round => ['control' => '999px', 'card' => '2rem'],
        };
    }
}
