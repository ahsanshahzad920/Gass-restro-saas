<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string $key
 * @property string $subject
 * @property string $body
 * @property array<array-key, mixed>|null $variables
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class EmailTemplate extends Model
{
    use HasTranslations;

    /** @var list<string> */
    public array $translatable = ['subject', 'body'];

    protected $fillable = [
        'key',
        'subject',
        'body',
        'variables',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'variables' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
