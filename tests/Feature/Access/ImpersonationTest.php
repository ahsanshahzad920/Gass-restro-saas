<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->superAdmin()->create();
    $this->tenant = restaurant('saffron-table', owner: User::factory()->create());
    $this->other = restaurant('harbour-grill');
});

function adminBrowser(User $admin)
{
    $browser = browser();
    $browser->post(central('login'), ['email' => $admin->email, 'password' => 'password']);
    $browser->post(central('two-factor-challenge'), ['code' => otp($admin)])->assertRedirect('/dashboard');

    return $browser;
}

function startImpersonating($browser, $tenant)
{
    $browser->post(central('user/confirm-password'), ['password' => 'password']);

    return $browser->post(central("admin/restaurants/{$tenant->ulid}/impersonate"), ['reason' => 'Support ticket 12']);
}

it('opens the dashboard with a banner, and returns in one click', function (): void {
    $browser = adminBrowser($this->admin);
    startImpersonating($browser, $this->tenant)->assertRedirect(central('dashboard/saffron-table'));

    $browser->get(central('dashboard/saffron-table'))->assertOk()->assertSee('You are viewing')->assertSee(route('impersonation.stop'), false);

    $browser->post(central('impersonation/stop'))->assertRedirect(central("admin/restaurants/{$this->tenant->ulid}"));
    $browser->get(central('admin'))->assertOk()->assertDontSee('You are viewing');
});

it('records the start, the end and everything between', function (): void {
    $browser = adminBrowser($this->admin);
    startImpersonating($browser, $this->tenant);
    $browser->post(central('dashboard/saffron-table/staff/invitations'), ['email' => 'new@example.com', 'role' => 'waiter'])->assertSessionHasNoErrors();
    $browser->post(central('impersonation/stop'));

    $log = Activity::query()->whereNotNull('impersonator_id')->orderBy('id')->get();

    expect($log->pluck('event')->all())->toBe(['impersonation.started', 'staff.invited', 'impersonation.ended'])
        ->and($log->pluck('impersonator_id')->unique()->all())->toBe([$this->admin->id])
        ->and($log->pluck('tenant_id')->unique()->all())->toBe([$this->tenant->id])
        ->and($log[0]->properties['reason'])->toBe('Support ticket 12')
        ->and($this->tenant->owner->fresh()->last_login_at)->toBeNull();
});

it('needs a super admin, a recent password and a reason', function (): void {
    $this->actingAs($this->other->owner)->post(central("admin/restaurants/{$this->tenant->ulid}/impersonate"), ['reason' => 'Curious about it'])->assertForbidden();

    $browser = adminBrowser($this->admin);
    $browser->post(central("admin/restaurants/{$this->tenant->ulid}/impersonate"), ['reason' => 'Support ticket'])->assertRedirect(central('user/confirm-password'));
    $browser->post(central('user/confirm-password'), ['password' => 'password']);
    $browser->post(central("admin/restaurants/{$this->tenant->ulid}/impersonate"), [])->assertSessionHasErrors('reason');
});

it('stays inside one restaurant and away from owner account pages', function (): void {
    // The same owner runs a second restaurant.
    restaurant('second-place', owner: $this->tenant->owner);
    $browser = adminBrowser($this->admin);
    startImpersonating($browser, $this->tenant);

    $browser->get(central('dashboard/second-place'))->assertNotFound();
    $browser->get(central('dashboard/harbour-grill'))->assertNotFound();

    foreach (['account/security', 'user/confirm-password', 'dashboard', 'admin', '/'] as $path) {
        $browser->get(central($path))->assertForbidden();
    }

    $browser->send('DELETE', central('user/two-factor-authentication'))->assertForbidden();
});

it('ends by itself after the time limit', function (): void {
    $browser = adminBrowser($this->admin);
    startImpersonating($browser, $this->tenant);
    $this->travel(61)->minutes();

    $browser->get(central('dashboard/saffron-table'))->assertRedirect(central('admin'));
});

it('ends at once when the admin loses their role', function (): void {
    $browser = adminBrowser($this->admin);
    startImpersonating($browser, $this->tenant);
    $this->admin->forceFill(['deactivated_at' => now()])->save();

    $browser->get(central('dashboard/saffron-table'))->assertRedirect(central('login'));
    $browser->get(central('dashboard/saffron-table'))->assertRedirect(central('login'));
});

it('returns to the admin on sign out, leaving the owner signed in elsewhere', function (): void {
    $remember = $this->tenant->owner->remember_token;
    $browser = adminBrowser($this->admin);
    startImpersonating($browser, $this->tenant);

    $browser->post(central('logout'))->assertRedirect(central('admin'));
    $browser->get(central('admin'))->assertOk();
    expect($this->tenant->owner->fresh()->remember_token)->toBe($remember);
});

it('cannot target another super admin', function (): void {
    $peer = User::factory()->superAdmin()->create();
    $owned = restaurant('admin-owned', owner: $peer);
    $browser = adminBrowser($this->admin);

    startImpersonating($browser, $owned)->assertForbidden();
    $browser->get(central('admin'))->assertOk();
});

it('cannot be started from a tampered request without admin rights', function (): void {
    $this->actingAs($this->tenant->owner->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()]))
        ->post(central('impersonation/stop'))->assertNotFound();
});
