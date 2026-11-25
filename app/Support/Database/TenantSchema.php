<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\Schema\Blueprint;

/**
 * Schema helpers that make MySQL itself enforce tenant isolation.
 *
 * Every tenant-owned parent exposes a UNIQUE (tenant_id, id) key, and every child points at it
 * with a composite foreign key. A row can therefore never reference a row of another tenant,
 * even if application code forgets a check.
 */
final class TenantSchema
{
    /**
     * Add the owning tenant column. Restrict on delete: tenants are soft deleted, and purging one
     * is an explicit, ordered operation rather than an accidental cascade.
     */
    public static function owned(Blueprint $table): void
    {
        $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
    }

    /** Make this table referencable by composite tenant foreign keys. */
    public static function referencable(Blueprint $table): void
    {
        $table->unique(['tenant_id', 'id'], $table->getTable().'_tenant_key');
    }

    /**
     * Add "$column" referencing "$parent" within the same tenant.
     *
     * SET NULL is deliberately not offered: on a composite key it would also null tenant_id.
     * Optional references use RESTRICT against soft-deleted parents instead.
     */
    public static function belongsTo(
        Blueprint $table,
        string $column,
        string $parent,
        bool $nullable = false,
        bool $cascade = false,
    ): void {
        $table->unsignedBigInteger($column)->nullable($nullable);

        $foreign = $table->foreign(['tenant_id', $column])->references(['tenant_id', 'id'])->on($parent);

        $cascade ? $foreign->cascadeOnDelete() : $foreign->restrictOnDelete();
    }
}
