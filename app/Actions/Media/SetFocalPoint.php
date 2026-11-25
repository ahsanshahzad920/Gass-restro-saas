<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Exceptions\Tenancy\CrossTenantWrite;
use App\Models\Media;
use App\Support\Media\FocalPoint;

final class SetFocalPoint
{
    public function handle(Media $media, FocalPoint $point): Media
    {
        // The media table is shared with the platform, so it is not covered by the tenant scope.
        if ($media->tenant_id !== tenant()?->getTenantKey()) {
            throw CrossTenantWrite::for(Media::class);
        }

        $media->setCustomProperty('focal', ['x' => $point->x, 'y' => $point->y])->save();

        return $media;
    }
}
