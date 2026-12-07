<?php

declare(strict_types=1);

use App\Filament\Platform\Resources\TenantResource\ViewTenant;
use App\Models\Activity;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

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

/** Platform > Restaurants > "Sign in as owner" (the old admin/restaurants/{ulid}/impersonate route was retired). */
function startImpersonating($browser, $tenant): void
{
    $browser->impersonate(test()->admin, $tenant);
}

it('opens the back office with a banner, and returns in one click', function (): void {
    $browser = adminBrowser($this->admin);
    startImpersonating($browser, $this->tenant);

    $browser->get(central('manage/saffron-table/hub'))->assertOk()->assertSee(__('Everything you do is logged under your name.'))->assertSee(route('impersonation.stop'), false);

    $browser->post(central('impersonation/stop'))->assertRedirect(central('admin/tenants/'.$this->tenant->getRouteKey()));
    $browser->get(central('admin'))->assertOk()->assertDontSee(__('Everything you do is logged under your name.'));
});

it('records the start, the end and everything between', function (): void {
    $browser = adminBrowser($this->admin);
    startImpersonating($browser, $this->tenant);
    $browser->post(central('manage/saffron-table/staff/invitations'), ['email' => 'new@example.com', 'role' => 'waiter'])->assertSessionHasNoErrors();
    $browser->post(central('impersonation/stop'));

    $log = Activity::query()->whereNotNull('impersonator_id')->orderBy('id')->get();

    expect($log->pluck('event')->all())->toBe(['impersonation.started', 'staff.invited', 'impersonation.ended'])
        ->and($log->pluck('impersonator_id')->unique()->all())->toBe([$this->admin->id])
        ->and($log->pluck('tenant_id')->unique()->all())->toBe([$this->tenant->id])
        ->and($log[0]->properties['reason'])->toBe('Support ticket 12')
        ->and($this->tenant->owner->fresh()->last_login_at)->toBeNull();
});

it('keeps people who are not platform admins out of the restaurant page with the action', function (): void {
    $this->actingAs($this->other->owner)->get(central('admin/tenants/'.$this->tenant->getRouteKey()))->assertRedirect();
});

it('needs a super admin, a recent password and a reason', function (): void {
    $this->actingAs($this->admin);
    Filament::setCurrentPanel('platform');
    $page = fn () => Livewire::test(ViewTenant::class, ['record' => $this->tenant->getRouteKey()]);
    $page()->callAction('impersonate', ['reason' => '', 'password' => 'password'])->assertHasActionErrors(['reason' => 'required']);
    $page()->callAction('impersonate', ['reason' => 'Support ticket', 'password' => 'wrong-one'])->assertHasActionErrors(['password']);
    expect(Activity::query()->where('event', 'impersonation.started')->exists())->toBeFalse();
});

it('stays inside one restaurant and away from owner account pages', function (): void {
    // The same owner runs a second restaurant.
    restaurant('second-place', owner: $this->tenant->owner);
    $browser = adminBrowser($this->admin);
    startImpersonating($browser, $this->tenant);

    $browser->get(central('manage/second-place/welcome'))->assertNotFound();
    $browser->get(central('manage/harbour-grill/welcome'))->assertNotFound();

    // Owner-only pages lead back to the back office with an explanation (no bare 403 for a GET).
    foreach (['account/security', 'user/confirm-password', 'dashboard', '/'] as $path) {
        $browser->get(central($path))->assertRedirect(central('manage/saffron-table/hub'));
    }
    // The Platform panel does not accept the owner: back to its sign-in, never the admin's view.
    $browser->get(central('admin'))->assertRedirect(central('admin/login'));

    $browser->send('DELETE', central('user/two-factor-authentication'))->assertForbidden();
});

it('ends by itself after the time limit', function (): void {
    $browser = adminBrowser($this->admin);
    startImpersonating($browser, $this->tenant);
    $this->travel(61)->minutes();

    $browser->get(central('manage/saffron-table/welcome'))->assertRedirect(central('admin/tenants/'.$this->tenant->getRouteKey()));
});

it('ends at once when the admin loses their role', function (): void {
    $browser = adminBrowser($this->admin);
    startImpersonating($browser, $this->tenant);
    $this->admin->forceFill(['deactivated_at' => now()])->save();

    $browser->get(central('manage/saffron-table/welcome'))->assertRedirect(central('login'));
    $browser->get(central('manage/saffron-table/welcome'))->assertRedirect(central('login'));
});

it('returns to the admin on sign out, leaving the owner signed in elsewhere', function (): void {
    $remember = $this->tenant->owner->remember_token;
    $browser = adminBrowser($this->admin);
    startImpersonating($browser, $this->tenant);

    $browser->post(central('logout'))->assertRedirect(central('admin/tenants/'.$this->tenant->getRouteKey()));
    $browser->get(central('admin'))->assertOk();
    expect($this->tenant->owner->fresh()->remember_token)->toBe($remember);
});

it('cannot target another super admin', function (): void {
    $peer = User::factory()->superAdmin()->create();
    $owned = restaurant('admin-owned', owner: $peer);
    $browser = adminBrowser($this->admin);

    expect(fn () => startImpersonating($browser, $owned))->toThrow(AuthorizationException::class);
    $browser->get(central('admin'))->assertOk();
});

it('cannot be started from a tampered request without admin rights', function (): void {
    $this->actingAs($this->tenant->owner->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()]))
        ->post(central('impersonation/stop'))->assertNotFound();
});
