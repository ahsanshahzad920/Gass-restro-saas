<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

Schedule::command('domains:recheck')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('auth:clear-resets')->everyFifteenMinutes();

Schedule::command('loyalty:expire')->dailyAt('03:30');

// HR leave accruals (and carryover/expiry on 1 January).
Schedule::command('hr:leave-accrual')->dailyAt('03:40')->onOneServer();

// Whole-platform database backups (spatie/laravel-backup). Restaurants make their own data backups on the Backups screen.
// Run through PlatformBackups::make so the file is recorded as a PlatformBackup row (what System health reads);
// a bare "backup:run" would make the file but leave the health card blind to it.
Schedule::command('backup:clean')->dailyAt('01:00')->onOneServer();
Schedule::call(fn () => app(\App\Support\Backups\PlatformBackups::class)->make('scheduled'))
    ->name('platform-db-backup')->dailyAt('01:30')->onOneServer();

// Subscriptions: trial reminders and ends, grace periods, period-end cancellations/downgrades, abandoned checkouts.
Schedule::command('billing:lifecycle')->hourly()->withoutOverlapping()->onOneServer();

// Temporary per-user platform permissions.
Schedule::command('permissions:expire-overrides')->everyFifteenMinutes()->onOneServer();

// Heartbeat for Platform › System health and the dashboard banner (scheduler must run every minute).
Schedule::call(fn () => Cache::put('scheduler:heartbeat', now()->toIso8601String(), now()->addDay()))->everyMinute()->name('scheduler-heartbeat');
Schedule::command('tenants:purge --deleted')->dailyAt('02:30')->onOneServer();
Schedule::command('webhooks:prune')->dailyAt('03:10')->onOneServer();
Schedule::command('audit:prune')->dailyAt('03:20')->onOneServer();

// Local checks only (tools/permission-check.mjs): a throw-away platform user + role, flagged is_test and removed afterwards.
Artisan::command('platform:test-fixtures {action : create|delete}', function (string $action): void {
    abort_if(app()->isProduction(), 403);
    if ($action === 'create') {
        Role::query()->firstOrCreate(['name' => 'test-no-access', 'guard_name' => 'web', 'tenant_id' => User::PLATFORM_TEAM], ['description' => 'Automated check: no permissions'])->forceFill(['is_test' => true])->save();
        $user = User::query()->firstOrNew(['email' => 'test-noaccess@example.test']);
        $user->forceFill(['name' => 'Test No Access', 'password' => Str::password(), 'email_verified_at' => now(), 'is_test' => true])->save();
        $user->setPlatformRole('test-no-access');
        $this->info('created');

        return;
    }
    User::query()->where('is_test', true)->get()->each(function (User $u): void {
        DB::table('model_has_roles')->where('model_type', User::class)->where('model_id', $u->id)->delete();
        DB::table('model_has_permissions')->where('model_type', User::class)->where('model_id', $u->id)->delete();
        $u->delete();
    });
    Role::query()->where('is_test', true)->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->info('deleted');
})->purpose('Create or delete the throw-away fixtures used by the local permission check');
