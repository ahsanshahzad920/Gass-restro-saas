<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $branch_id
 * @property string $business_date
 * @property int $last_number
 */
class OrderCounter extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['branch_id', 'business_date', 'last_number'];
}
