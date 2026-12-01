<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('domains:recheck')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('auth:clear-resets')->everyFifteenMinutes();

Schedule::command('loyalty:expire')->dailyAt('03:30');
