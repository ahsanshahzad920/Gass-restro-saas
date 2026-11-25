<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Exceptions\Tenancy\CrossTenantWrite;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Support\Database\TenantBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @mixin Model
 */
trait BelongsToTenant
{
    /** @use HasBuilder<TenantBuilder<static>> */
    use HasBuilder;

    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $active = tenant()?->getTenantKey();
            $assigned = $model->getAttribute('tenant_id');

            if ($active === null && $assigned === null) {
                throw TenantContextMissing::for($model::class);
            }

            if ($assigned === null) {
                $model->setAttribute('tenant_id', $active);

                return;
            }

            if ($active !== null && (int) $assigned !== (int) $active) {
                throw CrossTenantWrite::for($model::class);
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw CrossTenantWrite::for($model::class);
            }

            self::assertOwnedByActiveTenant($model);
        });

        static::deleting(function (Model $model): void {
            self::assertOwnedByActiveTenant($model);
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Deliberate cross-tenant access (platform admin, scheduled maintenance).
     *
     * @return TenantBuilder<static>
     */
    public static function withoutTenancy(): TenantBuilder
    {
        return static::query()->withoutGlobalScope(TenantScope::class);
    }

    /**
     * Saves and deletes run without global scopes, so they are pinned to the owning tenant here.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query)
    {
        parent::setKeysForSaveQuery($query);

        return $query->where('tenant_id', $this->getRawOriginal('tenant_id', $this->getAttribute('tenant_id')));
    }

    /**
     * @param  \Illuminate\Database\Query\Builder  $query
     * @return TenantBuilder<$this>
     */
    public function newEloquentBuilder($query): TenantBuilder
    {
        return TenantBuilder::forModel($this, $query);
    }

    private static function assertOwnedByActiveTenant(Model $model): void
    {
        $active = tenant()?->getTenantKey();

        if ($active !== null && (int) $model->getAttribute('tenant_id') !== (int) $active) {
            throw CrossTenantWrite::for($model::class);
        }
    }
}
