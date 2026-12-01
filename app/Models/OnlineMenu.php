<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $menu_id
 * @property string $name
 * @property string $slug
 * @property bool $is_active
 * @property bool $is_default
 */
class OnlineMenu extends Model
{
    use BelongsToTenant;

    protected $fillable = ['menu_id', 'name', 'slug', 'is_active', 'is_default'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_default' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Only one default per restaurant.
        static::saved(function (self $menu): void {
            if ($menu->is_default) {
                self::query()->whereKeyNot($menu->id)->where('is_default', true)->update(['is_default' => false]);
            }
        });
    }

    /** @return BelongsTo<Menu, $this> */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function url(?DiningTable $table = null): string
    {
        $tenant = tenant();
        $path = 'menu/'.$this->slug.($table !== null ? '?table='.$table->qr_token : '');

        return $tenant instanceof Tenant ? $tenant->url($path) : url($path);
    }
}
