<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int|null $branch_id
 * @property string $key
 * @property mixed $value
 */
class TenantSetting extends Model
{
    use BelongsToTenant;

    protected $fillable = ['branch_id', 'key', 'value'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
