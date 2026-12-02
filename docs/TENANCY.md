# Tenancy rules

Dine In keeps every restaurant in one database. A restaurant is a `Tenant`, and each row it owns carries a `tenant_id`.

## Layers of protection

| Layer | What it does | Where |
|---|---|---|
| Read scope | Filters every query, and throws if no restaurant is active | `App\Models\Scopes\TenantScope` |
| Write guard | Stamps `tenant_id`, refuses writes to another restaurant | `App\Models\Concerns\BelongsToTenant` |
| Builder guard | Closes Eloquent methods that skip scopes | `App\Support\Database\TenantBuilder` |
| Database | Composite `(tenant_id, id)` foreign keys | `App\Support\Database\TenantSchema` |
| Build rule | Rejects raw queries on tenant tables | `Tools\PHPStan\NoRawTenantQueriesRule` |

## Raw query rule

`vendor/bin/phpstan analyse` fails with `tenancy.rawQuery` when code in `app`, `routes`, `database/seeders` or `database/factories` does any of these:

| Rejected | Use instead |
|---|---|
| `DB::table('orders')` or any other tenant-owned table | The model |
| `DB::table($variable)` | The model |
| `DB::select()`, `DB::statement()` and similar on SQL that names a tenant table | The model |
| The same methods with SQL that is not a constant string | The model |
| `DB::query()` | The model |
| `getQuery()`, `withoutGlobalScopes()`, `newQueryWithoutScopes()` or `newModelQuery()` on a model or Eloquent builder | `withoutTenancy()` if the access is deliberate |
| `DB::connection()->table()` and an injected `ConnectionInterface` | The model |

Raw queries on platform tables such as `plans` are allowed. So is `DB::transaction()`.

The rule does not inspect joins inside an Eloquent query, or SQL fragments passed to `whereRaw()` and `selectRaw()`. The base query is still scoped there. Join tenant tables on `tenant_id` as well as the id.

### Allowing a class

Reports may need raw SQL. To allow one:

1. Put the SQL in its own class and filter on `tenant_id` in every statement.
2. Add a test proving it returns nothing from another restaurant.
3. Add the class to `tenancyRawQueryAllowList` in `phpstan.neon`.
4. Add a row below.

| Allowed class | Reason |
|---|---|
| `App\Support\Database\TenantBuilder` | Implements the guard itself |
| `App\Actions\Tenants\PurgeTenant` | Permanently deletes one restaurant: every table with its tenant_id (found from the schema) for that one id only. Only test restaurants and restaurants deleted more than 30 days ago. |

Migrations are not analysed. They run without a restaurant and change structure rather than read data.

The list of tenant-owned tables is in `tools/PHPStan/tenant-tables.neon`. A test compares it with the live schema. Run `php artisan tenancy:tables` after adding a table.

## Working with a restaurant

- Run code for a restaurant with `$tenant->run(fn () => ...)`.
- Use `Model::withoutTenancy()` only for deliberate platform access.
- Queued jobs remember the active restaurant. A job dispatched without one must not use tenant models.
- Cache tenant data with `App\Support\Tenancy\TenantCache`, never with plain cache keys.

## Adding a tenant table

1. Call `TenantSchema::owned($table)`, and `TenantSchema::referencable($table)` if other tables point at it.
2. Reference tenant tables with `TenantSchema::belongsTo()`.
3. Add `BelongsToTenant` to the model.
4. Run `php artisan tenancy:tables` and the tests.

### `App\Jobs\ExportRestaurantData`

The owner's full data export reads every tenant table. Every query it makes has an explicit `where tenant_id = ?` for the export's own restaurant, and a test checks that a second restaurant's rows never appear in the file.
