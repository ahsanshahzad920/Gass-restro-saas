<?php

declare(strict_types=1);

use App\Enums\MembershipStatus;
use App\Enums\TenantRole;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;

function panel(Tenant $tenant, string $path = ''): string
{
    return central("manage/{$tenant->slug}".($path === '' ? '' : "/{$path}"));
}

const SCREENS = ['branches', 'staff', 'taxes', 'roles', 'settings', 'localization', 'notification-settings', 'my-notifications', 'activity', 'sign-ins', 'storage', 'exports'];

it('opens every screen for the owner', function (string $screen): void {
    $tenant = restaurant();

    $this->actingAs($tenant->owner)->get(panel($tenant, $screen))->assertOk();
})->with(SCREENS);

it('limits screens by permission', function (string $role, array $allowed): void {
    $tenant = restaurant();
    $user = staffOf($tenant, $role);

    foreach (SCREENS as $screen) {
        $response = $this->actingAs($user)->get(panel($tenant, $screen));
        in_array($screen, $allowed, true) ? $response->assertOk() : $response->assertForbidden();
    }
})->with([
    'cashier' => [TenantRole::Cashier->value, ['my-notifications']],
    'accountant' => [TenantRole::Accountant->value, ['branches', 'taxes', 'activity', 'my-notifications', 'exports']],
    'manager' => [TenantRole::Manager->value, ['branches', 'staff', 'taxes', 'settings', 'localization', 'notification-settings', 'my-notifications', 'activity', 'sign-ins', 'storage', 'exports']],
]);

it('hides another restaurant behind a 404', function (): void {
    $mine = restaurant('first-place');
    $theirs = restaurant('second-place');

    $this->actingAs($mine->owner)->get(panel($theirs, 'branches'))->assertNotFound();
});

it('sends guests to sign in', function (): void {
    $tenant = restaurant();

    $this->get(panel($tenant, 'branches'))->assertRedirect();
    expect(auth()->check())->toBeFalse();
});

it('keeps suspended staff out', function (): void {
    $tenant = restaurant();
    $user = staffOf($tenant, TenantRole::Manager->value);
    $tenant->run(fn () => Membership::query()->where('user_id', $user->id)->update(['status' => MembershipStatus::Disabled]));

    expect($this->actingAs(User::query()->findOrFail($user->id))->get(panel($tenant, 'branches'))->status())->toBeIn([403, 404]);
});
