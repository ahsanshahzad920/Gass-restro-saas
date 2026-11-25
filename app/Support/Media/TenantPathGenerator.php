<?php

declare(strict_types=1);

namespace App\Support\Media;

use App\Models\Media as TenantMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGenerator;

/** Groups files by restaurant, so one can be exported or purged without touching another. */
final class TenantPathGenerator implements PathGenerator
{
    public function getPath(Media $media): string
    {
        $owner = $media instanceof TenantMedia && $media->tenant_id !== null ? "tenants/{$media->tenant_id}" : 'platform';

        return "{$owner}/{$media->uuid}/";
    }

    public function getPathForConversions(Media $media): string
    {
        return $this->getPath($media).'conversions/';
    }

    public function getPathForResponsiveImages(Media $media): string
    {
        return $this->getPath($media).'responsive/';
    }
}
