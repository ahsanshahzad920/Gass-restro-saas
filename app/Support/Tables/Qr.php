<?php

declare(strict_types=1);

namespace App\Support\Tables;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR codes for any address, as SVG (printing) or PNG (sharing). */
final class Qr
{
    public static function svg(string $url, int $size = 240): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))->writeString($url);
    }

    public static function png(string $url, int $size = 600): string
    {
        return (new Writer(new GDLibRenderer($size, 2)))->writeString($url);
    }
}
