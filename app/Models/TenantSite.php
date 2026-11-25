<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string|null $tagline
 * @property string|null $about
 * @property array<array-key, mixed>|null $theme
 * @property array<array-key, mixed>|null $sections
 * @property array<array-key, mixed>|null $hero
 * @property array<array-key, mixed>|null $seo
 * @property array<array-key, mixed>|null $social_links
 * @property array<array-key, mixed>|null $locales
 * @property array<array-key, mixed>|null $ordering
 * @property array<array-key, mixed>|null $receipt
 * @property bool $is_published
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class TenantSite extends Model implements HasMedia
{
    use BelongsToTenant, HasTranslations, InteractsWithMedia;

    /** @var list<string> */
    public array $translatable = ['tagline', 'about'];

    protected $fillable = [
        'tagline',
        'about',
        'theme',
        'sections',
        'hero',
        'seo',
        'social_links',
        'locales',
        'ordering',
        'receipt',
        'is_published',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'theme' => 'array',
            'sections' => 'array',
            'hero' => 'array',
            'seo' => 'array',
            'social_links' => 'array',
            'locales' => 'array',
            'ordering' => 'array',
            'receipt' => 'array',
            'is_published' => 'boolean',
        ];
    }
}
