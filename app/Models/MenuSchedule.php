<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int|null $menu_category_id
 * @property int|null $menu_item_id
 * @property array<array-key, mixed> $weekdays
 * @property string $starts_at
 * @property string $ends_at
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class MenuSchedule extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'menu_category_id',
        'menu_item_id',
        'weekdays',
        'starts_at',
        'ends_at',
        'starts_on',
        'ends_on',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $schedule): void {
            if (($schedule->menu_category_id === null) === ($schedule->menu_item_id === null)) {
                throw ValidationException::withMessages([
                    'menu_item_id' => __('Choose either a category or a menu item for this schedule.'),
                ]);
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'weekdays' => 'array',
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    /** @return BelongsTo<MenuCategory, $this> */
    public function menuCategory(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class);
    }

    /** @return BelongsTo<MenuItem, $this> */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
