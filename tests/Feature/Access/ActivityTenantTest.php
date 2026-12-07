<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\User;
use Spatie\Permission\Models\Role;

// Regression: platform roles have tenant_id 0 (the platform permission team). Logging an action on one
// copied that 0 into activity_log.tenant_id, which has a foreign key to tenants, so seeding failed.
it('logs actions on platform roles as platform activity, not as restaurant 0', function () {
    $role = Role::query()->where('tenant_id', User::PLATFORM_TEAM)->firstOrFail();

    activity('platform')->performedOn($role)->event('role.test')->log('Changed a platform role');

    expect(Activity::query()->where('event', 'role.test')->sole()->tenant_id)->toBeNull();
});

it('still files central actions on a restaurant record under that restaurant', function () {
    $tenant = restaurant();
    $role = $tenant->run(fn () => Role::query()->create(['name' => 'Test role', 'guard_name' => 'web', 'tenant_id' => $tenant->id]));

    activity('platform')->performedOn($role)->event('role.test')->log('Changed a restaurant role');

    expect(Activity::query()->where('event', 'role.test')->sole()->tenant_id)->toBe($tenant->id);
});
