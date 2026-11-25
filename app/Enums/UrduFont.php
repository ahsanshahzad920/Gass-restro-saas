<?php

declare(strict_types=1);

namespace App\Enums;

/** Chosen per restaurant for its public site. Dashboards always use Vazirmatn. */
enum UrduFont: string
{
    case Nastaliq = 'nastaliq';
    case Vazirmatn = 'vazirmatn';

    public function stack(): string
    {
        return match ($this) {
            self::Nastaliq => "'Noto Nastaliq Urdu', serif",
            self::Vazirmatn => "'Vazirmatn Variable', sans-serif",
        };
    }

    /** Nastaliq letters climb and fall, so lines need more room. */
    public function lineHeight(): string
    {
        return $this === self::Nastaliq ? '2.15' : '1.75';
    }
}
