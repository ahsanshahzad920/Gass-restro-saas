<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Models\User;

it('forces super admins and owners to enrol', function (Closure $make): void {
    [$user, $path] = $make();

    $this->actingAs($user)->get(central($path))->assertRedirect(central('account/security'));
})->with([
    'super admin' => [function (): array {
        $user = User::factory()->create();
        $user->makeSuperAdmin();

        return [$user, 'admin'];
    }],
    'owner, dashboard' => [fn (): array => [restaurant(owner: User::factory()->create())->owner, 'dashboard']],
    'owner, panel' => [fn (): array => [restaurant(owner: User::factory()->create())->owner, 'dashboard/saffron-table']],
]);

it('leaves it optional for staff until the owner requires it', function (): void {
    $tenant = restaurant();
    $waiter = staffOf($tenant, 'waiter');

    $this->actingAs($waiter)->get(central('manage/saffron-table/welcome'))->assertOk();

    $this->actingAs($tenant->owner)->put(central('manage/saffron-table/staff-security'), ['require_staff_two_factor' => 1])->assertRedirect();

    $this->actingAs($waiter)->get(central('manage/saffron-table/welcome'))->assertRedirect(central('account/security'));
});

it('lets only the owner change the staff policy', function (): void {
    $tenant = restaurant();
    $manager = staffOf($tenant, 'manager');

    $this->actingAs($manager)->put(central('manage/saffron-table/staff-security'), ['require_staff_two_factor' => 1])->assertForbidden();

    expect(Tenant::query()->find($tenant->id)->require_staff_two_factor)->toBeFalse();
});

it('asks for a code at sign in and rejects a wrong one', function (): void {
    $user = restaurant()->owner;
    $browser = browser();

    $browser->post(central('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(central('two-factor-challenge'));
    $browser->get(central('dashboard'))->assertRedirect(central('login'));
    $browser->post(central('two-factor-challenge'), ['code' => '000000'])->assertRedirect();
    $browser->get(central('dashboard'))->assertRedirect(central('login'));

    $browser->post(central('login'), ['email' => $user->email, 'password' => 'password']);
    $browser->post(central('two-factor-challenge'), ['code' => otp($user)])->assertRedirect('/dashboard');
    $browser->get(central('manage/saffron-table/welcome'))->assertOk();
});

it('accepts a recovery code once', function (): void {
    $user = restaurant()->owner;

    foreach ([true, false] as $works) {
        $browser = browser();
        $browser->post(central('login'), ['email' => $user->email, 'password' => 'password']);
        $browser->post(central('two-factor-challenge'), ['recovery_code' => 'recovery-one']);
        $browser->get(central('manage/saffron-table/welcome'))->assertStatus($works ? 200 : 302);
    }
});

it('enrols through the security page', function (): void {
    $user = restaurant(owner: User::factory()->create())->owner;
    $browser = browser();
    $browser->post(central('login'), ['email' => $user->email, 'password' => 'password']);
    $browser->get(central('account/security'))->assertRedirect(central('user/confirm-password'));
    $browser->post(central('user/confirm-password'), ['password' => 'password'])->assertRedirect();
    $browser->post(central('user/two-factor-authentication'));
    $browser->get(central('account/security'))->assertOk()->assertSee('svg', false);
    $browser->post(central('user/confirmed-two-factor-authentication'), ['code' => otp($user->fresh())])->assertSessionHasNoErrors();
    $browser->get(central('account/security'))->assertOk()->assertSee($user->fresh()->recoveryCodes()[0]);
    $browser->get(central('manage/saffron-table/welcome'))->assertOk();
});

it('cannot be turned off by people who need it', function (): void {
    $owner = restaurant()->owner;

    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
        ->from(central('account/security'))->delete(central('user/two-factor-authentication'))->assertSessionHasErrors('two_factor');

    expect($owner->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

it('can be turned off by staff when optional', function (): void {
    $tenant = restaurant();
    $waiter = staffOf($tenant, 'waiter', User::factory()->withTwoFactor()->create());

    $this->actingAs($waiter)->withSession(['auth.password_confirmed_at' => time()])
        ->delete(central('user/two-factor-authentication'))->assertSessionHasNoErrors();

    expect($waiter->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});
