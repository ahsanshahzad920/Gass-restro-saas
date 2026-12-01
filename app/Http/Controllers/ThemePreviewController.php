<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Website\ThemeRegistry;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Serves a theme's preview image (preview.png, or the SVG mockup) for the Appearance screen. */
final class ThemePreviewController
{
    public function __invoke(string $theme, ThemeRegistry $themes): BinaryFileResponse
    {
        $file = $themes->find($theme)?->previewFile();
        abort_if($file === null, 404);

        return response()->file($file, ['Cache-Control' => 'public, max-age=86400', 'Content-Type' => str_ends_with($file, '.svg') ? 'image/svg+xml' : 'image/png']);
    }
}
