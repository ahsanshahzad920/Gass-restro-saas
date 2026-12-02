<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DomainDnsStatus;
use App\Enums\DomainSslStatus;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\DomainFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A custom domain. Subdomains are derived from the tenant slug and never stored.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $domain
 * @property bool $is_primary
 * @property string $verification_token
 * @property DomainDnsStatus $dns_status
 * @property string|null $dns_error
 * @property int $check_count
 * @property int $failure_count
 * @property CarbonImmutable|null $verified_at
 * @property DomainSslStatus $ssl_status
 * @property CarbonImmutable|null $last_checked_at
 * @property CarbonImmutable|null $created_at
 */
class Domain extends Model
{
    /** @use HasFactory<DomainFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = ['domain'];

    protected $attributes = ['type' => 'custom', 'is_primary' => false, 'dns_status' => 'pending', 'ssl_status' => 'pending', 'check_count' => 0, 'failure_count' => 0];

    protected static function booted(): void
    {
        static::creating(function (self $domain): void {
            $domain->domain = Str::lower($domain->domain);
            $domain->verification_token ??= Str::random(40);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'dns_status' => DomainDnsStatus::class,
            'ssl_status' => DomainSslStatus::class,
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function txtName(): string
    {
        return config('dinein.dns.txt_prefix').'.'.$this->domain;
    }
}
