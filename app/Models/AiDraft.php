<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DraftStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An order being built in an AI conversation. Never seen by the kitchen; it becomes a real order only
 * through PlaceOrder after the customer presses Confirm.
 *
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int $ai_conversation_id
 * @property int $branch_id
 * @property int|null $order_id
 * @property DraftStatus $status
 * @property int $version
 * @property string $order_type
 * @property list<array<string, mixed>>|null $lines
 * @property array<string, mixed>|null $contact
 * @property string|null $voucher_code
 * @property array<string, mixed>|null $quote
 * @property string|null $failure_reason
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class AiDraft extends Model
{
    use BelongsToTenant;
    use HasPublicUlid;

    protected $fillable = ['ai_conversation_id', 'branch_id', 'status', 'order_type', 'lines', 'contact', 'voucher_code', 'quote', 'expires_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => DraftStatus::class, 'lines' => 'array', 'contact' => 'array', 'quote' => 'array', 'expires_at' => 'datetime'];
    }

    /** @return BelongsTo<AiConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }
}
