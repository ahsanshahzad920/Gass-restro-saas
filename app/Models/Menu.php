<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Pivots\TenantPivot;
use App\Support\Branches\BusinessDay;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * A menu groups categories for a channel (online, POS) at some branches and hours.
 * No branches means every branch; no hours means all day.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property bool $is_online
 * @property bool $is_pos
 * @property bool $is_active
 * @property int $sort
 * @property-read Collection<int, Branch> $branches
 * @property-read Collection<int, MenuHour> $hours
 * @property-read Collection<int, MenuCategory> $categories
 */
class Menu extends Model
{
    use BelongsToTenant, HasTranslations, LogsActivity, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $fillable = ['name', 'description', 'is_online', 'is_pos', 'is_active', 'sort'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_online' => 'boolean', 'is_pos' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return BelongsToMany<Branch, $this, TenantPivot> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->using(TenantPivot::class);
    }

    /** @return BelongsToMany<MenuCategory, $this, TenantPivot> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(MenuCategory::class, 'menu_category_menu')->using(TenantPivot::class)->withPivot('sort')->orderByPivot('sort');
    }

    /** @return HasMany<MenuHour, $this> */
    public function hours(): HasMany
    {
        return $this->hasMany(MenuHour::class);
    }

    /**
     * Menus open now (or at $at) at a branch, for a channel.
     *
     * @return Collection<int, Menu>
     */
    public static function openAt(Branch $branch, string $channel, ?CarbonInterface $at = null): Collection
    {
        $local = ($at ?? now())->copy()->setTimezone(BusinessDay::timezone($branch));

        return self::forChannel($branch, $channel)
            ->filter(fn (Menu $menu): bool => $menu->hours->isEmpty() || $menu->hours->contains(fn (MenuHour $h): bool => $h->covers($local)))
            ->values();
    }

    /**
     * Every active menu for a channel at a branch, ignoring hours. Lets the website show the whole
     * browsable menu even when the restaurant is closed; ordering is gated separately (openAt / Hours).
     *
     * @return Collection<int, Menu>
     */
    public static function forChannel(Branch $branch, string $channel): Collection
    {
        return self::query()
            ->with(['hours', 'branches', 'categories'])
            ->where('is_active', true)
            ->where($channel === 'pos' ? 'is_pos' : 'is_online', true)
            ->where(fn (Builder $q) => $q->doesntHave('branches')->orWhereHas('branches', fn (Builder $b) => $b->whereKey($branch->id)))
            ->orderBy('sort')
            ->get();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('menus')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
