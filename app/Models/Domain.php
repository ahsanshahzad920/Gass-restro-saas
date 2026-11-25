<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DomainSslStatus;
use App\Enums\DomainType;
use Database\Factories\DomainFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Stancl\Tenancy\Database\Models\Domain as BaseDomain;

/**
 * Not tenant scoped: a domain is looked up to find out which tenant is being visited.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $domain
 * @property DomainType $type
 * @property bool $is_primary
 */
class Domain extends BaseDomain
{
    /** @use HasFactory<DomainFactory> */
    use HasFactory;

    protected $guarded = ['*'];

    protected $fillable = ['domain', 'type', 'is_primary'];

    protected $hidden = ['verification_token'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => DomainType::class,
            'ssl_status' => DomainSslStatus::class,
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }
}
