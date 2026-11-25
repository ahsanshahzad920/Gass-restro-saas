<?php

declare(strict_types=1);

namespace App\Support\Database;

use App\Exceptions\Tenancy\CrossTenantWrite;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use LogicException;

/**
 * Closes the Eloquent methods that skip global scopes, and with them tenant isolation.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class TenantBuilder extends Builder
{
    /**
     * @template TOwner of Model
     *
     * @param  TOwner  $model
     * @return self<TOwner>
     */
    public static function forModel(Model $model, \Illuminate\Database\Query\Builder $query): self
    {
        return (new self($query))->setModel($model);
    }

    /** Eloquent deletes through the raw query here, which would reach the rows of every tenant. */
    public function forceDelete(): mixed
    {
        return $this->withoutGlobalScope(SoftDeletingScope::class)->toBase()->delete();
    }

    /** @param array<array-key, mixed> $values */
    public function insert(array $values): bool
    {
        return $this->getQuery()->insert($this->ownedRows($values));
    }

    /** @param array<array-key, mixed> $values */
    public function insertOrIgnore(array $values): int
    {
        return $this->getQuery()->insertOrIgnore($this->ownedRows($values));
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  string|null  $sequence
     */
    public function insertGetId(array $values, $sequence = null): int
    {
        return (int) $this->getQuery()->insertGetId($this->ownedRows($values)[0], $sequence);
    }

    /**
     * ON DUPLICATE KEY UPDATE matches any unique key, so a known id would overwrite another tenant.
     *
     * @param  array<array-key, mixed>  $values
     * @param  array<array-key, mixed>|string  $uniqueBy
     * @param  array<array-key, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw new LogicException('upsert() cannot be tenant scoped. Use updateOrCreate(), or update() inside a transaction.');
    }

    private function refuseUnscoped(string $method): never
    {
        throw new LogicException("{$method}() cannot be tenant scoped.");
    }

    public function insertUsing(mixed ...$arguments): never
    {
        $this->refuseUnscoped('insertUsing');
    }

    public function insertOrIgnoreUsing(mixed ...$arguments): never
    {
        $this->refuseUnscoped('insertOrIgnoreUsing');
    }

    public function insertOrIgnoreReturning(mixed ...$arguments): never
    {
        $this->refuseUnscoped('insertOrIgnoreReturning');
    }

    public function truncate(): never
    {
        throw new LogicException('truncate() would erase the rows of every tenant.');
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return list<array<string, mixed>>
     */
    private function ownedRows(array $values): array
    {
        $active = tenant()?->getTenantKey();
        $rows = is_array(reset($values)) ? array_values($values) : [$values];

        foreach ($rows as &$row) {
            $row['tenant_id'] ??= $active;

            if ($row['tenant_id'] === null) {
                throw TenantContextMissing::for($this->model::class);
            }

            if ($active !== null && (int) $row['tenant_id'] !== (int) $active) {
                throw CrossTenantWrite::for($this->model::class);
            }
        }

        return $rows;
    }
}
