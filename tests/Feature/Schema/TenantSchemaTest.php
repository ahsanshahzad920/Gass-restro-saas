<?php

declare(strict_types=1);

use App\Models\Concerns\BelongsToTenant;
use App\Models\Domain;
use App\Support\Database\TenantTables;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/*
 * These inspect the real schema, so a table added later without isolation fails the build.
 */

it('references tenant-owned tables only through composite tenant keys', function (): void {
    $owned = tenantOwnedTables();
    $checked = 0;

    foreach ($owned as $table) {
        foreach (Schema::getForeignKeys($table) as $key) {
            if (! in_array($key['foreign_table'], $owned, true)) {
                continue;
            }

            expect($key['columns'][0])->toBe('tenant_id', "{$table} -> {$key['foreign_table']}")
                ->and($key['foreign_columns'])->toBe(['tenant_id', 'id'], "{$table} -> {$key['foreign_table']}");
            $checked++;
        }
    }

    expect(count($owned))->toBeGreaterThan(40)->and($checked)->toBeGreaterThan(40);
});

it('leads an index with tenant_id on every tenant-owned table', function (): void {
    foreach (tenantOwnedTables() as $table) {
        $leading = array_map(fn (array $index): string => $index['columns'][0], Schema::getIndexes($table));

        expect($leading)->toContain('tenant_id');
    }
});

it('applies the tenant scope to every model of a tenant-owned table', function (): void {
    $owned = tenantOwnedTables();
    $scoped = [];

    foreach (File::files(app_path('Models')) as $file) {
        $class = 'App\\Models\\'.$file->getFilenameWithoutExtension();
        $model = new $class;
        assert($model instanceof Model);
        $isScoped = in_array(BelongsToTenant::class, class_uses_recursive($class), true);

        // A domain identifies the tenant, so it must be readable before one is known.
        if (in_array($model->getTable(), $owned, true) && $class !== Domain::class) {
            expect($isScoped)->toBeTrue("{$class} must use BelongsToTenant");
            $scoped[] = $class;
        } else {
            expect($isScoped)->toBeFalse("{$class} has no mandatory tenant_id");
        }
    }

    expect(count($scoped))->toBeGreaterThan(35);
});

it('never allows tenant_id to be mass assigned', function (): void {
    foreach (File::files(app_path('Models')) as $file) {
        $class = 'App\\Models\\'.$file->getFilenameWithoutExtension();

        expect((new $class)->isFillable('tenant_id'))->toBeFalse($class);
    }
});

it('stores money only as integers', function (): void {
    $seen = 0;

    foreach (Schema::getTableListing(schema: (string) config('database.connections.mysql.database'), schemaQualified: false) as $table) {
        foreach (Schema::getColumns($table) as $column) {
            expect($column['type_name'])->not->toBeIn(['float', 'double'], "{$table}.{$column['name']}");

            if (str_ends_with($column['name'], '_minor')) {
                expect($column['type_name'])->toBe('bigint', "{$table}.{$column['name']}");
                $seen++;
            }
        }
    }

    expect($seen)->toBeGreaterThan(40);
});

it('has the indexes required by the brief', function (string $table, array $columns): void {
    $found = collect(Schema::getIndexes($table))
        ->contains(fn (array $index): bool => array_slice($index['columns'], 0, count($columns)) === $columns);

    expect($found)->toBeTrue();
})->with([
    ['orders', ['tenant_id', 'status', 'created_at']],
    ['menu_items', ['tenant_id', 'menu_category_id', 'is_active', 'sort']],
]);

it('rolls every migration back', function (): void {
    $this->artisan('migrate:rollback', ['--force' => true])->assertSuccessful();

    expect(Schema::hasTable('tenants'))->toBeFalse();

    $this->artisan('migrate', ['--force' => true])->assertSuccessful();

    expect(Schema::hasTable('tenants'))->toBeTrue();
});

it('keeps the static analysis table list in step with the schema', function (): void {
    $listed = array_values(array_filter(array_map(
        fn (string $line): ?string => preg_match('/^ {8}- (\w+)$/', $line, $m) === 1 ? $m[1] : null,
        File::lines(base_path('tools/PHPStan/tenant-tables.neon'))->all(),
    )));

    expect($listed)->toBe(app(TenantTables::class)->all());
});
