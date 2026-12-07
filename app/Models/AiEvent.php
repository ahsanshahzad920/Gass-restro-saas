<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A measurable assistant event (analytics count only these).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $ai_conversation_id
 * @property string $type
 * @property array<string, mixed>|null $meta
 * @property CarbonImmutable|null $created_at
 */
class AiEvent extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['ai_conversation_id', 'type', 'meta'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['meta' => 'array'];
    }
}
