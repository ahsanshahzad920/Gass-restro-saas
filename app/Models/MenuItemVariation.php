<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\MenuItemVariationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $menu_item_id
 * @property string $name
 * @property string|null $sku
 * @property int $price_minor
 * @property bool $is_default
 * @property bool $is_active
 * @property int $sort
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class MenuItemVariation extends Model
{
    /** @use HasFactory<MenuItemVariationFactory> */
    use BelongsToTenant, HasFactory, HasTranslations, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $fillable = [
        'menu_item_id',
        'name',
        'sku',
        'price_minor',
        'is_default',
        'is_active',
        'sort',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<MenuItem, $this> */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
