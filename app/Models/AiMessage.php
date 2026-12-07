<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $ai_conversation_id
 * @property string $role
 * @property list<array<string, mixed>> $content
 * @property int $tokens_in
 * @property int $tokens_out
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class AiMessage extends Model
{
    use BelongsToTenant;

    protected $fillable = ['ai_conversation_id', 'role', 'content', 'tokens_in', 'tokens_out'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['content' => 'array'];
    }
}
