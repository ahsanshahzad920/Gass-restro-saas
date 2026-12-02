<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A contact or demo request from the landing page.
 *
 * @property int $id
 * @property string $type
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $restaurant
 * @property string|null $country_code
 * @property string|null $message
 * @property string $status
 * @property int|null $assigned_to_id
 * @property string|null $notes
 * @property int|null $tenant_id
 * @property string|null $ip
 * @property CarbonImmutable|null $created_at
 */
class ContactRequest extends Model
{
    protected $fillable = ['type', 'name', 'email', 'phone', 'restaurant', 'country_code', 'message', 'status', 'assigned_to_id', 'notes', 'tenant_id', 'ip'];

    /** @return BelongsTo<User, $this> */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }
}
