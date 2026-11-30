<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $module
 * @property bool $is_enabled
 */
class TenantModule extends Model
{
    use BelongsToTenant;

    protected $fillable = ['module', 'is_enabled'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }
}
