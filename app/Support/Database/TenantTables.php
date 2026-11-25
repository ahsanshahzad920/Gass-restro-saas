<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Every table holding a tenant_id, including those where it is optional. */
final class TenantTables
{
    /** Permission tables use tenant_id as a team key and are guarded by spatie/laravel-permission. */
    private const array EXCEPT = ['roles', 'model_has_roles', 'model_has_permissions'];

    /** @return list<string> */
    public function all(): array
    {
        $tables = Schema::getTableListing(schema: DB::connection()->getDatabaseName(), schemaQualified: false);

        $owned = array_filter($tables, fn (string $table): bool => ! in_array($table, self::EXCEPT, true)
            && in_array('tenant_id', Schema::getColumnListing($table), true));

        sort($owned);

        return $owned;
    }
}
