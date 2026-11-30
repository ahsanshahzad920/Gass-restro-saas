<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cash put into or taken out of a drawer outside a sale, with a reason.
 *
 * @property int $id
 * @property int $pos_session_id
 * @property string $type
 * @property int $amount_minor
 * @property int|null $reason_id
 * @property string|null $note
 * @property int|null $user_id
 */
class CashMovement extends Model
{
    use BelongsToTenant;

    protected $fillable = ['pos_session_id', 'type', 'amount_minor', 'reason_id', 'note', 'user_id'];

    /** @return BelongsTo<PosSession, $this> */
    public function posSession(): BelongsTo
    {
        return $this->belongsTo(PosSession::class);
    }

    /** @return BelongsTo<Reason, $this> */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(Reason::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
