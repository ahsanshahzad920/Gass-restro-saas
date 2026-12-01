<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Support\Website\Website;

/** Any change to this content clears the restaurant's cached website pages. */
trait TouchesWebsite
{
    protected static function bootTouchesWebsite(): void
    {
        static::saved(fn () => Website::bump());
        static::deleted(fn () => Website::bump());
    }
}
