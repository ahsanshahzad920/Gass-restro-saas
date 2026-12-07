<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConversationStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One chat between a website visitor and the AI ordering assistant.
 *
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int|null $customer_id
 * @property string $session_hash
 * @property ConversationStatus $status
 * @property string $stage
 * @property string|null $summary
 * @property string|null $locale
 * @property int $message_count
 * @property int $tokens_in
 * @property int $tokens_out
 * @property CarbonImmutable|null $last_activity_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class AiConversation extends Model
{
    use BelongsToTenant;
    use HasPublicUlid;

    protected $fillable = ['customer_id', 'session_hash', 'status', 'stage', 'summary', 'locale'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => ConversationStatus::class, 'last_activity_at' => 'datetime'];
    }

    /** @return HasMany<AiMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class);
    }

    /** @return HasMany<AiDraft, $this> */
    public function drafts(): HasMany
    {
        return $this->hasMany(AiDraft::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
