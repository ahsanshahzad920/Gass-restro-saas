<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A kind of employee document (passport, visa, contract…), optionally with an expiry date. */
class DocumentType extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_document_types';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['requires_expiry' => 'boolean', 'is_active' => 'boolean'];
    }
}
