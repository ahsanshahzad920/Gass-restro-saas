<?php

declare(strict_types=1);

namespace App\Support\Website;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** Rich text from the restaurant (blog posts, custom pages) is cleaned before it reaches a visitor. */
final class Html
{
    private static ?HtmlSanitizer $sanitizer = null;

    public static function clean(string $html): string
    {
        self::$sanitizer ??= new HtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->allowSafeElements()
                ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
                ->allowMediaSchemes(['https', 'http'])
                ->allowRelativeLinks()
                ->allowRelativeMedias()
                ->forceAttribute('a', 'rel', 'noopener noreferrer')
                ->dropElement('style')
                ->dropElement('script'),
        );

        return self::$sanitizer->sanitize($html);
    }
}
