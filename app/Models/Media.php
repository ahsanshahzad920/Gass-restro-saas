<?php

declare(strict_types=1);

namespace App\Models;

use Spatie\MediaLibrary\MediaCollections\Models\Media as BaseMedia;

/**
 * @property int|null $tenant_id
 */
class Media extends BaseMedia
{
    protected $guarded = ['id', 'tenant_id'];

    protected static function booted(): void
    {
        static::creating(function (self $media): void {
            $media->tenant_id = $media->model?->getAttributes()['tenant_id'] ?? tenant()?->getTenantKey();
        });
    }
}
