<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone who signed up to a restaurant's newsletter on its website.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $email
 * @property string $locale
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class SiteSubscriber extends Model
{
    use BelongsToTenant;

    protected $fillable = ['email', 'locale'];
}
