<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $slug
 * @property string $title
 * @property string|null $body
 * @property bool $is_published
 * @property int $sort
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TenantPage extends Model
{
    use BelongsToTenant, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['title', 'body'];

    protected $fillable = [
        'slug',
        'title',
        'body',
        'is_published',
        'sort',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }
}
