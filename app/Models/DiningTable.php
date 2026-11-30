<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiningTableStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonImmutable;
use Database\Factories\DiningTableFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int $branch_id
 * @property int|null $dining_area_id
 * @property string $name
 * @property int $seats
 * @property DiningTableStatus $status
 * @property string $qr_token
 * @property bool $is_active
 * @property string $shape
 * @property int $pos_x
 * @property int $pos_y
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class DiningTable extends Model
{
    /** @use HasFactory<DiningTableFactory> */
    use BelongsToTenant, HasFactory, HasPublicUlid, SoftDeletes;

    protected $fillable = [
        'shape',
        'pos_x',
        'pos_y',
        'branch_id',
        'dining_area_id',
        'name',
        'seats',
        'status',
        'is_active',
        'sort',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $table): void {
            $table->qr_token ??= Str::random(40);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => DiningTableStatus::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<DiningArea, $this> */
    public function diningArea(): BelongsTo
    {
        return $this->belongsTo(DiningArea::class);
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
