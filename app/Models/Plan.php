<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\ForgetsTenantPlan;
use Carbon\CarbonImmutable;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string $key
 * @property string $type standard, complimentary or demo
 * @property string $name
 * @property string|null $tagline
 * @property string|null $description
 * @property array<string, string>|null $gateway_ids
 * @property array<array-key, mixed> $limits
 * @property array<array-key, mixed> $features
 * @property int $trial_days
 * @property bool $is_popular
 * @property bool $is_active
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use ForgetsTenantPlan, HasFactory, HasTranslations, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'tagline', 'description'];

    protected $fillable = [
        'key',
        'type',
        'name',
        'tagline',
        'description',
        'gateway_ids',
        'limits',
        'features',
        'trial_days',
        'is_popular',
        'is_active',
        'sort',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'limits' => 'array',
            'features' => 'array',
            'gateway_ids' => 'array',
            'is_popular' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<PlanPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(PlanPrice::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** @return BelongsToMany<Template, $this> */
    public function templates(): BelongsToMany
    {
        return $this->belongsToMany(Template::class);
    }
}
