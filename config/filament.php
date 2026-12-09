<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default filesystem disk
    |--------------------------------------------------------------------------
    |
    | Where a back-office upload is written when the field does not say. Filament
    | otherwise falls back to the application's default disk, which is the private
    | one: a restaurant's logo would land where no website visitor can read it,
    | and the page would ask for a signed URL it cannot produce.
    |
    | A field holding something genuinely private says ->disk('local') itself.
    |
    */

    'default_filesystem_disk' => env('FILAMENT_FILESYSTEM_DISK', env('MEDIA_DISK', 'public')),

];
