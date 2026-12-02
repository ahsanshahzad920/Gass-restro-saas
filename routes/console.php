<?php

declare(strict_types=1);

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
