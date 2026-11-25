<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Fail-closed tenant scope.
 *
 * The stock scope silently returns the rows of every tenant when tenancy is not initialised, so a
 * single route missing its middleware becomes a data leak. This one throws instead.
 *
 * @implements Scope<Model>
 */
final class TenantScope implements Scope
{
    /** @param Builder<covariant Model> $builder */
    public function apply(Builder $builder, Model $model): void
    {
        $tenant = tenant();

        if ($tenant === null) {
            throw TenantContextMissing::for($model::class);
        }

        $builder->where($model->qualifyColumn('tenant_id'), $tenant->getTenantKey());
    }
}
