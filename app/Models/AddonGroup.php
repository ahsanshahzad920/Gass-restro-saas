<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Pivots\TenantPivot;
use Carbon\CarbonImmutable;
use Database\Factories\AddonGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string|null $internal_name
 * @property int $min_select
 * @property int|null $max_select
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class AddonGroup extends Model
{
    /** @use HasFactory<AddonGroupFactory> */
    use BelongsToTenant, HasFactory, HasTranslations, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $fillable = [
        'name',
        'internal_name',
        'min_select',
        'max_select',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Addon, $this> */
    public function addons(): HasMany
    {
        return $this->hasMany(Addon::class)->orderBy('sort');
    }

    /** @return BelongsToMany<MenuItem, $this, TenantPivot> */
    public function menuItems(): BelongsToMany
    {
        return $this->belongsToMany(MenuItem::class, 'addon_group_menu_item')->using(TenantPivot::class);
    }
}
