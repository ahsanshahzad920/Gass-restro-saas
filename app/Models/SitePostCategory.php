<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\LogsWebsiteActivity;
use App\Models\Concerns\TouchesWebsite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string $slug
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class SitePostCategory extends Model
{
    use BelongsToTenant, HasTranslations, LogsWebsiteActivity, TouchesWebsite;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $fillable = ['name', 'slug', 'sort'];

    /** @return HasMany<SitePost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(SitePost::class);
    }
}
