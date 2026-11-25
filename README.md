# Dine In

Multi-tenant restaurant website builder. Restaurants sign up, pick a template, publish a menu and take orders on their own site.

Laravel 13, PHP 8.4, MySQL 8, Livewire 4, Filament 5 and Tailwind 4.

## Status

Phase 1 of 10 (database schema) is complete. Installation, queue and deployment guides arrive in phase 10.

## Requirements

- PHP 8.4.20 or newer with `bcmath`, `intl`, `gd`, `pdo_mysql` and `zip`
- **MySQL 8.0.16 or newer. It is the only officially supported database.** MariaDB, PostgreSQL and SQLite are untested and unsupported.
- Redis in production

Follow [docs/SETUP-LOCAL.md](docs/SETUP-LOCAL.md) to run it locally.

## Checks

| Command | Purpose |
|---|---|
| `composer check` | Everything below that must pass before a merge |
| `vendor/bin/pest` | Tests. Needs a MySQL database named `dinein_test` |
| `vendor/bin/phpstan analyse` | Static analysis, level 6 |
| `vendor/bin/pint --test` | Code style |
| `php artisan docs:erd` | Regenerates [docs/ERD.md](docs/ERD.md) |

Tests run on MySQL 8, because they cover composite foreign keys, check constraints and generated columns.

## Tenant isolation

Read [docs/TENANCY.md](docs/TENANCY.md) before writing a query. Raw queries on restaurant data fail the build.
