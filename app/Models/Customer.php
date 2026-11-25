<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicUlid;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Someone ordering from one restaurant. The same person at another restaurant is a separate record.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $ulid
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $password
 * @property int $orders_count
 * @property int $total_spent_minor
 */
class Customer extends Authenticatable
{
    /** @use HasFactory<CustomerFactory> */
    use BelongsToTenant, HasApiTokens, HasFactory, HasPublicUlid, Notifiable, SoftDeletes;

    protected $fillable = ['name', 'email', 'phone', 'password', 'locale', 'accepts_marketing', 'notes'];

    protected $hidden = ['password', 'remember_token', 'notes', 'account_email'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_order_at' => 'datetime',
            'accepts_marketing' => 'boolean',
            'is_blocked' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function isGuest(): bool
    {
        return $this->password === null;
    }

    /** @return HasMany<CustomerAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<Reservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
