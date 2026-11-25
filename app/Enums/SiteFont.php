<?php

declare(strict_types=1);

namespace App\Enums;

/** Fonts a template may use. All are open licence (OFL) and self-hosted. */
enum SiteFont: string
{
    case Bricolage = 'bricolage';
    case Figtree = 'figtree';
    case YoungSerif = 'young-serif';

    public function stack(): string
    {
        return match ($this) {
            self::Bricolage => "'Bricolage Grotesque Variable', 'Vazirmatn Variable', ui-sans-serif, system-ui, sans-serif",
            self::Figtree => "'Figtree Variable', 'Vazirmatn Variable', ui-sans-serif, system-ui, sans-serif",
            self::YoungSerif => "'Young Serif', 'Vazirmatn Variable', ui-serif, Georgia, serif",
        };
    }
}
