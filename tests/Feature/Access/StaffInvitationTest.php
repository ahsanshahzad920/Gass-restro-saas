<?php

declare(strict_types=1);

use App\Actions\Staff\AcceptInvitation;
use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\StaffInvited;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Notification::fake();
    $this->tenant = restaurant();
});

function invite(string $email = 'new@example.com', string $role = 'waiter'): string
{
    test()->actingAs(test()->tenant->owner)->post(central('manage/saffron-table/staff/invitations'), compact('email', 'role'))->assertSessionHasNoErrors();
    auth()->guard('web')->logoutCurrentDevice();
    $url = '';
    Notification::assertSentTo(new AnonymousNotifiable, StaffInvited::class, function ($n) use (&$url): bool {
        $url = $n->url;

        return true;
    });

    return $url;
}

$accept = ['name' => 'Noor', 'password' => 'long-password-1', 'password_confirmation' => 'long-password-1'];

it('takes someone new from link to dashboard with the right role', function () use ($accept): void {
    $url = invite();
    $browser = browser();
    $browser->get($url)->assertOk()->assertSee('new@example.com');
    $browser->post($url, $accept)->assertRedirect(central('manage/saffron-table/welcome'));
    $browser->get(central('manage/saffron-table/welcome'))->assertOk();
    $browser->get(central('manage/saffron-table/staff'))->assertForbidden();

    $user = User::query()->where('email', 'new@example.com')->sole();
    expect($user->hasVerifiedEmail())->toBeTrue();
    $this->tenant->run(fn () => expect($user->getRoleNames()->all())->toBe(['waiter']));
});

it('works once', function () use ($accept): void {
    $url = invite();
    browser()->post($url, $accept)->assertRedirect();
    browser()->post($url, $accept)->assertStatus(410);
    browser()->get($url)->assertOk()->assertSee('no longer valid');
});

it('rejects tampered, expired, replaced and cancelled links', function () use ($accept): void {
    $first = invite();
    browser()->get(str_replace('token=', 'token=x', $first))->assertForbidden();

    $second = invite();
    browser()->post($first, $accept)->assertStatus(410);

    StaffInvitation::withoutTenancy()->whereNull('revoked_at')->first()->forceFill(['revoked_at' => now()])->save();
    browser()->post($second, $accept)->assertStatus(410);

    $third = invite();
    $this->travel(8)->days();
    browser()->post($third, $accept)->assertForbidden();

    expect(User::query()->where('email', 'new@example.com')->exists())->toBeFalse();
});

it('makes existing users sign in, and never changes their password', function () use ($accept): void {
    $user = User::factory()->create(['email' => 'new@example.com']);
    $hash = $user->password;
    $url = invite();

    $browser = browser();
    $browser->get($url)->assertRedirect(central('login'));
    $browser->post($url, $accept)->assertForbidden();
    $browser->post(central('login'), ['email' => 'new@example.com', 'password' => 'password'])->assertRedirectContains('/invitations/');
    $browser->post($url)->assertRedirect(central('manage/saffron-table/welcome'));

    expect($user->fresh()->password)->toBe($hash);
});

it('cannot be accepted by someone else', function (): void {
    $url = invite();
    $this->actingAs(User::factory()->create())->post($url)->assertForbidden();
});

it('only stores a hash of the link', function (): void {
    parse_str((string) parse_url(invite(), PHP_URL_QUERY), $query);

    expect(StaffInvitation::withoutTenancy()->sole()->token_hash)->toBe(hash('sha256', $query['token']));
});

it('does not let anyone grant ownership, platform rights or more than they have', function (): void {
    $manager = staffOf($this->tenant, 'manager');

    foreach (['owner', 'super-admin', 'made-up'] as $role) {
        $this->actingAs($this->tenant->owner)->post(central('manage/saffron-table/staff/invitations'), ['email' => 'x@example.com', 'role' => $role])->assertSessionHasErrors('role');
    }

    $this->actingAs($manager)->post(central('manage/saffron-table/staff/invitations'), ['email' => 'x@example.com', 'role' => 'kitchen'])->assertSessionHasNoErrors();
    $this->actingAs(staffOf($this->tenant, 'waiter'))->post(central('manage/saffron-table/staff/invitations'), ['email' => 'y@example.com', 'role' => 'waiter'])->assertForbidden();
});

it('locks out removed staff at once and protects the owner', function (): void {
    $waiter = staffOf($this->tenant, 'waiter');
    $manager = staffOf($this->tenant, 'manager');
    $of = fn (User $user) => Membership::withoutTenancy()->where('user_id', $user->id)->sole();

    $this->actingAs($waiter)->get(central('manage/saffron-table/welcome'))->assertOk();
    $this->actingAs($manager)->put(central('manage/saffron-table/staff/'.$of($waiter)->id))->assertSessionHasNoErrors();
    expect($of($waiter)->status)->toBe(MembershipStatus::Disabled);
    $this->actingAs($waiter)->get(central('manage/saffron-table/welcome'))->assertNotFound();

    $this->actingAs($manager)->put(central('manage/saffron-table/staff/'.$of($this->tenant->owner)->id))->assertForbidden();
    $this->actingAs($manager)->put(central('manage/saffron-table/staff/'.$of($manager)->id))->assertForbidden();
});

it('sends platform users without a restaurant to an empty list', function (): void {
    $this->actingAs(User::factory()->create())->get(central('dashboard'))->assertOk()->assertSee('do not work at a restaurant');
});

it('rechecks the invitation under a lock, so two clicks at once cannot both succeed', function (): void {
    invite();
    $stale = StaffInvitation::withoutTenancy()->with('tenant')->sole();
    $user = User::factory()->create(['email' => 'new@example.com']);

    // Cancelled after this request loaded it.
    StaffInvitation::withoutTenancy()->sole()->forceFill(['revoked_at' => now()])->save();

    expect(fn () => app(AcceptInvitation::class)->handle($stale, $user))->toThrow(ValidationException::class)
        ->and(Membership::withoutTenancy()->where('user_id', $user->id)->exists())->toBeFalse();
});
