<?php

declare(strict_types=1);

namespace App\Support\Design;

use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/** Inlines a local Lucide icon. Decorative unless a label is given. */
final class Icon
{
    /** @var array<string, string> */
    private static array $cache = [];

    public static function svg(string $name, string $class = 'size-5', ?string $label = null): HtmlString
    {
        if (preg_match('/^[a-z0-9-]+$/', $name) !== 1) {
            throw new InvalidArgumentException("Invalid icon name [{$name}].");
        }

        $body = self::$cache[$name] ??= self::read($name);
        $access = $label === null ? 'aria-hidden="true"' : 'role="img" aria-label="'.e($label).'"';

        return new HtmlString('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="'.e($class).'" '.$access.'>'.$body.'</svg>');
    }

    private static function read(string $name): string
    {
        $path = resource_path("svg/lucide/{$name}.svg");

        if (! is_file($path) || preg_match('/<svg[^>]*>(.*)<\/svg>/s', (string) file_get_contents($path), $match) !== 1) {
            throw new InvalidArgumentException("Icon [{$name}] is not in resources/svg/lucide.");
        }

        return trim($match[1]);
    }
}
