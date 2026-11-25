<?php

declare(strict_types=1);

namespace App\Support\Media;

use App\Models\Media;
use InvalidArgumentException;

/** The part of a photo that must stay visible in any crop, in percent from the top left. */
final readonly class FocalPoint
{
    public function __construct(public int $x = 50, public int $y = 50)
    {
        if (min($x, $y) < 0 || max($x, $y) > 100) {
            throw new InvalidArgumentException('A focal point is between 0 and 100.');
        }
    }

    public static function of(Media $media): self
    {
        $saved = $media->getCustomProperty('focal');

        return is_array($saved) && isset($saved['x'], $saved['y'])
            ? new self(max(0, min(100, (int) $saved['x'])), max(0, min(100, (int) $saved['y'])))
            : new self;
    }

    /** For object-position. Photos are never mirrored, so this does not change in RTL. */
    public function css(): string
    {
        return "{$this->x}% {$this->y}%";
    }
}
