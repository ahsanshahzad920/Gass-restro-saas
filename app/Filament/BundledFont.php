<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\FontProviders\Contracts\FontProvider;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/** The theme stylesheet already carries the fonts, so nothing is loaded from elsewhere. */
final class BundledFont implements FontProvider
{
    /** @param array<string, mixed>|null $preload */
    public function getHtml(string $family, ?string $url = null, ?array $preload = null): Htmlable
    {
        return new HtmlString('');
    }
}
