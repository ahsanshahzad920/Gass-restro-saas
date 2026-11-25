# Dine In

Multi-tenant restaurant website builder. Restaurants sign up, pick a template, publish a menu and take orders on their own site.

Laravel 13, PHP 8.4, MySQL 8, Livewire 4, Filament 5 and Tailwind 4.

## Status

Phase 1 of 10 (database schema) is complete. Installation, queue and deployment guides arrive in phase 10.

## Local setup

1. Use PHP 8.4.20 or newer with `bcmath`, `intl`, `gd`, `pdo_mysql` and `zip`.
2. `composer install`
3. `cp .env.example .env`, then set the database and cache values. Use `REDIS_CLIENT=predis` if phpredis is unavailable.
4. `php artisan key:generate`
5. `php artisan migrate`

## Checks

| Command | Purpose |
|---|---|
| `vendor/bin/pest` | Tests. Needs a MySQL database named `dinein_test` |
| `vendor/bin/phpstan analyse` | Static analysis, level 6 |
| `vendor/bin/pint --test` | Code style |
| `php artisan docs:erd` | Regenerates [docs/ERD.md](docs/ERD.md) |

Tests must run on MySQL or MariaDB. They cover composite foreign keys, check constraints and generated columns, which SQLite does not enforce in the same way.

## Tenant isolation

- Models of tenant-owned tables use `App\Models\Concerns\BelongsToTenant`. Querying one without an active tenant throws an exception.
- Run code for a restaurant with `$tenant->run(fn () => ...)`. Use `Model::withoutTenancy()` only for deliberate platform-level access.
- `DB::table()` bypasses Eloquent scoping. Add `tenant_id` conditions by hand when using it.
- In migrations, use `TenantSchema::owned()`, `TenantSchema::referencable()` and `TenantSchema::belongsTo()`. Tests fail if a new tenant table skips them.
