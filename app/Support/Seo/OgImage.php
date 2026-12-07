<?php

declare(strict_types=1);

namespace App\Support\Seo;

use Illuminate\Support\Facades\Storage;

/**
 * A 1200×630 link-preview picture when there is no logo or photo: the name in large type on the brand
 * colour, a short line under it. Made once per text and colour, kept on the public disk.
 */
final class OgImage
{
    private const int W = 1200;

    private const int H = 630;

    public static function url(string $title, string $subtitle = '', string $hex = '#1f2937'): string
    {
        $path = 'og/'.sha1($title.'|'.$subtitle.'|'.$hex.'|v1').'.png';
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            $disk->put($path, self::render($title, $subtitle, $hex));
        }

        return $disk->url($path);
    }

    public static function render(string $title, string $subtitle, string $hex): string
    {
        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        $plain = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        $img = imagecreatetruecolor(self::W, self::H);
        [$r, $g, $b] = self::rgb($hex);
        $bg = (int) imagecolorallocate($img, $r, $g, $b);
        // Dark text on light brand colours, white on dark ones.
        $light = (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160;
        $ink = $light ? (int) imagecolorallocate($img, 17, 24, 39) : (int) imagecolorallocate($img, 255, 255, 255);
        $soft = $light ? (int) imagecolorallocatealpha($img, 17, 24, 39, 40) : (int) imagecolorallocatealpha($img, 255, 255, 255, 40);
        imagefilledrectangle($img, 0, 0, self::W, self::H, $bg);
        imagefilledrectangle($img, 80, 470, 200, 478, $ink);

        // Largest size (up to 96 px) at which the title fits in two lines.
        $lines = [$title];
        $size = 96;
        for (; $size >= 40; $size -= 4) {
            $lines = self::wrap($title, $font, $size, self::W - 160);
            if (count($lines) <= 2) {
                break;
            }
        }
        $y = 300 - (count($lines) - 1) * (int) ($size * 0.6);
        foreach (array_slice($lines, 0, 2) as $line) {
            imagettftext($img, $size, 0, 80, $y, $ink, $font, $line);
            $y += (int) ($size * 1.25);
        }
        if ($subtitle !== '') {
            imagettftext($img, 30, 0, 80, 540, $soft, $plain, self::wrap($subtitle, $plain, 30, self::W - 160)[0] ?? '');
        }

        ob_start();
        imagepng($img);
        imagedestroy($img);

        return (string) ob_get_clean();
    }

    /** @return list<string> */
    private static function wrap(string $text, string $font, int $size, int $width): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/', trim($text)) ?: [] as $word) {
            $try = $line === '' ? $word : $line.' '.$word;
            $box = imagettfbbox($size, 0, $font, $try);
            if ($box !== false && $width < $box[2] - $box[0] && $line !== '') {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }

        return [...$lines, ...($line !== '' ? [$line] : [])];
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim(trim($hex), '#');
        $hex = strlen($hex) === 3 ? $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2] : str_pad(substr($hex, 0, 6), 6, '0');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }
}
