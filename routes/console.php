<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Schedule::command('domains:recheck')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('auth:clear-resets')->everyFifteenMinutes();

Schedule::command('loyalty:expire')->dailyAt('03:30');

// Whole-platform database backups (spatie/laravel-backup). Restaurants make their own data backups on the Backups screen.
Schedule::command('backup:clean')->dailyAt('01:00')->onOneServer();
Schedule::command('backup:run --only-db')->dailyAt('01:30')->onOneServer();

// Subscriptions: trial reminders and ends, grace periods, period-end cancellations/downgrades, abandoned checkouts.
Schedule::command('billing:lifecycle')->hourly()->withoutOverlapping()->onOneServer();

// Temporary per-user platform permissions.
Schedule::command('permissions:expire-overrides')->everyFifteenMinutes()->onOneServer();

// Heartbeat for Platform › System health and the dashboard banner (scheduler must run every minute).
Schedule::call(fn () => Cache::put('scheduler:heartbeat', now()->toIso8601String(), now()->addDay()))->everyMinute()->name('scheduler-heartbeat');
Schedule::command('tenants:purge --deleted')->dailyAt('02:30')->onOneServer();
Schedule::command('webhooks:prune')->dailyAt('03:10')->onOneServer();
Schedule::command('audit:prune')->dailyAt('03:20')->onOneServer();
