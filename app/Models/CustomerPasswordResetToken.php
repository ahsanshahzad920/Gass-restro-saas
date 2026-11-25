<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $tenant_id
 * @property string $email
 * @property string $token
 * @property CarbonImmutable|null $created_at
 */
class CustomerPasswordResetToken extends Model
{
    use BelongsToTenant;

    public const null UPDATED_AT = null;

    protected $primaryKey = 'email';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['email', 'token'];

    protected $hidden = ['token'];
}
