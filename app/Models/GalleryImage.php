<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string|null $caption
 * @property bool $is_visible
 * @property int $sort
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GalleryImage extends Model implements HasMedia
{
    use BelongsToTenant, HasTranslations, InteractsWithMedia;

    /** @var list<string> */
    public array $translatable = ['caption'];

    protected $fillable = [
        'caption',
        'is_visible',
        'sort',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
        ];
    }
}
