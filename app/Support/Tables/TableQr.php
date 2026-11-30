<?php

declare(strict_types=1);

namespace App\Support\Tables;

use App\Models\DiningTable;
use App\Models\Tenant;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;

/** The QR code on a table opens the online menu for that table. Renewing it invalidates printed codes. */
final class TableQr
{
    public static function url(DiningTable $table): string
    {
        $tenant = tenant();

        return $tenant instanceof Tenant ? $tenant->url('t/'.$table->qr_token) : url('t/'.$table->qr_token);
    }

    public static function svg(DiningTable $table, int $size = 240): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd));

        return $writer->writeString(self::url($table));
    }

    public static function renew(DiningTable $table): void
    {
        $table->forceFill(['qr_token' => Str::random(40)])->save();
        activity('tables')->causedBy(auth()->user())->performedOn($table)->event('table.qr_renewed')->log('Table QR code renewed');
    }
}
