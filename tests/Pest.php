<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Stancl\Tenancy\Tenancy;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

afterEach(function (): void {
    if (function_exists('tenancy') && app()->bound(Tenancy::class)) {
        tenancy()->end();
    }
})->in('Feature');

/**
 * Tables whose rows always belong to exactly one tenant.
 *
 * @return list<string>
 */
function tenantOwnedTables(): array
{
    $tables = Schema::getTableListing(schema: (string) config('database.connections.mysql.database'), schemaQualified: false);

    return array_values(array_filter($tables, function (string $table): bool {
        // spatie/permission scopes its own tables by team.
        if (in_array($table, ['roles', 'model_has_roles', 'model_has_permissions'], true)) {
            return false;
        }

        foreach (Schema::getColumns($table) as $column) {
            if ($column['name'] === 'tenant_id') {
                return ! $column['nullable'];
            }
        }

        return false;
    }));
}
