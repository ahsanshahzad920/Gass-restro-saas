<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int|null $tenant_id
 * @property string $author_name
 * @property string|null $author_role
 * @property string $quote
 * @property int|null $rating
 * @property bool $is_visible
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Testimonial extends Model implements HasMedia
{
    use HasTranslations, InteractsWithMedia;

    /** @var list<string> */
    public array $translatable = ['quote'];

    protected $fillable = [
        'author_name',
        'author_role',
        'quote',
        'rating',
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

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
