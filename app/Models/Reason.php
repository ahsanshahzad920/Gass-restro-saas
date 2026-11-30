<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReasonType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int $tenant_id
 * @property ReasonType $type
 * @property array<string, string> $label
 * @property bool $is_active
 * @property int $sort
 */
class Reason extends Model
{
    use BelongsToTenant, HasTranslations, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['label'];

    protected $fillable = ['type', 'label', 'is_active', 'sort'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => ReasonType::class, 'is_active' => 'boolean'];
    }
}
