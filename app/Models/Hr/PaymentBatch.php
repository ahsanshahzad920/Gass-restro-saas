<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A batch that settles wages (to employees) or remits liabilities (tax, social security). */
class PaymentBatch extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_payment_batches';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['total_minor' => 'integer', 'paid_at' => 'datetime'];
    }
}
