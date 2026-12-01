<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $dashboard
 * @property list<array{key: string, visible: bool}> $widgets
 */
class DashboardLayout extends Model
{
    use BelongsToTenant;

    protected $fillable = ['user_id', 'dashboard', 'widgets'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['widgets' => 'array'];
    }
}
