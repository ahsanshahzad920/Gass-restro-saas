<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\LogsWebsiteActivity;
use App\Models\Concerns\TouchesWebsite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $slug
 * @property string $title
 * @property string|null $body
 * @property bool $is_published
 * @property array<int, array<string, mixed>>|null $blocks
 * @property array<string, mixed>|null $seo
 * @property bool $show_in_nav
 * @property bool $show_in_footer
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class TenantPage extends Model
{
    use BelongsToTenant, HasTranslations, LogsWebsiteActivity, TouchesWebsite;

    /** @var list<string> */
    public array $translatable = ['title', 'body'];

    protected $fillable = [
        'slug',
        'title',
        'body',
        'is_published',
        'sort',
        'blocks',
        'seo',
        'show_in_nav',
        'show_in_footer',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'blocks' => 'array',
            'seo' => 'array',
            'show_in_nav' => 'boolean',
            'show_in_footer' => 'boolean',
        ];
    }
}
