# Dine In

Multi-tenant restaurant website builder. Restaurants sign up, pick a template, publish a menu and take orders on their own site.

Laravel 13, PHP 8.4, MySQL 8, Livewire 4, Filament 5 and Tailwind 4.

## Status

Phases 1 to 3 of 10 (database schema; auth, roles and tenancy; design system), module infrastructure (M0) and the foundation wave (W1) are complete. The restaurant back office is at `/manage/{restaurant}`. Demo data: `php artisan db:seed --class=DemoSeeder` (password `long-password-1`). Deployment guides arrive in phase 10.

## Requirements

- PHP 8.4.20 or newer with `bcmath`, `intl`, `gd`, `pdo_mysql` and `zip`
- **MySQL 8.0.16 or newer. It is the only officially supported database.** MariaDB, PostgreSQL and SQLite are untested and unsupported.
- Redis in production

Follow [docs/SETUP-LOCAL.md](docs/SETUP-LOCAL.md) to run it locally.

## Checks

| Command | Purpose |
|---|---|
| `composer check` | Everything below that must pass before a merge |
| `composer check:ui` | Build, size budgets, accessibility, keyboard and snapshot tests |
| `vendor/bin/pest` | Tests. Needs a MySQL database named `dinein_test` |
| `vendor/bin/phpstan analyse` | Static analysis, level 6 |
| `vendor/bin/pint --test` | Code style |
| `php artisan docs:erd` | Regenerates [docs/ERD.md](docs/ERD.md) |

Tests run on MySQL 8, because they cover composite foreign keys, check constraints and generated columns.

Custom domains and TLS are covered in [docs/CUSTOM-DOMAINS.md](docs/CUSTOM-DOMAINS.md), and deferred work in [docs/BACKLOG.md](docs/BACKLOG.md). The design system is in [docs/DESIGN.md](docs/DESIGN.md).

If the only super admin loses their second factor, run `php artisan user:reset-2fa EMAIL --reason="..."` on the server.

## Tenant isolation

Read [docs/TENANCY.md](docs/TENANCY.md) before writing a query. Raw queries on restaurant data fail the build.
