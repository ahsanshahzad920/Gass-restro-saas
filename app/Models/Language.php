<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TextDirection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $native_name
 * @property TextDirection $direction
 * @property bool $is_active
 * @property bool $is_default
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Language extends Model
{
    protected $fillable = [
        'code',
        'name',
        'native_name',
        'direction',
        'is_active',
        'is_default',
        'sort',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'direction' => TextDirection::class,
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    /** @return HasMany<TranslationOverride, $this> */
    public function overrides(): HasMany
    {
        return $this->hasMany(TranslationOverride::class);
    }
}
