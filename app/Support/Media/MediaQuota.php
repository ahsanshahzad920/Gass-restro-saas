<?php

declare(strict_types=1);

namespace App\Support\Media;

use App\Enums\UsageMetric;
use App\Models\Media;
use App\Models\Tenant;
use App\Support\Tenancy\TenantPlan;
use Illuminate\Validation\ValidationException;

/**
 * Storage per restaurant against its plan. A plan without a limit is unlimited.
 * A restaurant without a running plan gets the small default from config.
 */
final readonly class MediaQuota
{
    public function __construct(private TenantPlan $plan) {}

    public function usedBytes(int $tenantId): int
    {
        return (int) Media::query()->where('tenant_id', $tenantId)->sum('size');
    }

    public function limitBytes(int $tenantId): ?int
    {
        $tenant = Tenant::query()->find($tenantId);
        $plan = $tenant === null ? null : $this->plan->current($tenant);

        if ($plan === null) {
            return (int) config('dinein.media_default_mb', 100) * 1024 * 1024;
        }

        $limits = $plan->limits;

        if (! array_key_exists(UsageMetric::StorageMb->value, $limits) || $limits[UsageMetric::StorageMb->value] === null) {
            return null;
        }

        return (int) $limits[UsageMetric::StorageMb->value] * 1024 * 1024;
    }

    public function ensureRoomFor(int $tenantId, int $bytes): void
    {
        $limit = $this->limitBytes($tenantId);

        if ($limit !== null && $this->usedBytes($tenantId) + $bytes > $limit) {
            throw ValidationException::withMessages(['file' => __('Your storage is full (:limit). Delete unused photos or move to a bigger plan.', ['limit' => self::human($limit)])]);
        }
    }

    public static function human(int $bytes): string
    {
        return $bytes >= 1024 ** 3 ? round($bytes / 1024 ** 3, 1).' GB' : round($bytes / 1024 ** 2, 1).' MB';
    }
}
