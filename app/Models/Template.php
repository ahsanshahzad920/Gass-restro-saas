<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TemplateCategory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property TemplateCategory $category
 * @property string $version
 * @property array<array-key, mixed> $config
 * @property bool $is_enabled
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Template extends Model implements HasMedia
{
    use HasTranslations, InteractsWithMedia;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $fillable = [
        'key',
        'name',
        'description',
        'category',
        'version',
        'config',
        'is_enabled',
        'sort',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'category' => TemplateCategory::class,
            'config' => 'array',
            'is_enabled' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Plan, $this> */
    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class);
    }
}
