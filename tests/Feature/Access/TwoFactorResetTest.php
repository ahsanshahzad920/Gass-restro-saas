<?php

declare(strict_types=1);

use App\Actions\Security\ResetTwoFactor;
use App\Models\Activity;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Notifications\TwoFactorWasReset;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    $this->admin = User::factory()->superAdmin()->create();
    $this->tenant = restaurant();
    $this->owner = $this->tenant->owner;
});

function resetUrl(User $user): string
{
    return central("admin/users/{$user->ulid}/reset-two-factor");
}

$valid = ['reason' => 'Lost phone, checked by call', 'password' => 'password'];

it('resets, logs and emails', function () use ($valid): void {
    $this->actingAs($this->admin)->post(resetUrl($this->owner), $valid)->assertSessionHasNoErrors();

    expect($this->owner->fresh())->two_factor_secret->toBeNull()->two_factor_recovery_codes->toBeNull()
        ->two_factor_confirmed_at->toBeNull()->must_enrol_two_factor->toBeTrue();

    $log = Activity::query()->where('event', 'two_factor.reset')->sole();
    expect($log)->causer_id->toBe($this->admin->id)->subject_id->toBe($this->owner->id)
        ->and($log->properties['reason'])->toBe($valid['reason']);

    Notification::assertSentTo($this->owner, TwoFactorWasReset::class, function ($notification) use ($valid): bool {
        $mail = $notification->toMail($this->owner);

        return ! str_contains(implode(' ', [...$mail->introLines, ...$mail->outroLines]), $valid['reason']);
    });
});

it('needs the password of the admin and a reason', function (array $data, string $error): void {
    $this->actingAs($this->admin)->post(resetUrl($this->owner), $data)->assertSessionHasErrorsIn('resetTwoFactor', $error);

    expect($this->owner->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    Notification::assertNothingSent();
})->with([
    'wrong password' => [['reason' => 'Lost phone', 'password' => 'nope'], 'password'],
    'password of the user' => [['reason' => 'Lost phone', 'password' => ''], 'password'],
    'no reason' => [['password' => 'password'], 'reason'],
    'short reason' => [['reason' => 'abc', 'password' => 'password'], 'reason'],
]);

it('is for super admins only', function () use ($valid): void {
    $manager = staffOf($this->tenant, 'manager');

    $this->actingAs($this->owner)->post(resetUrl($manager), $valid)->assertForbidden();
    $this->actingAs($this->owner)->get(central('admin/users'))->assertForbidden();
});

it('cannot be used on yourself', function () use ($valid): void {
    $this->actingAs($this->admin)->post(resetUrl($this->admin), $valid)->assertForbidden();
    $this->actingAs($this->admin)->get(central("admin/users/{$this->admin->ulid}"))->assertOk()->assertDontSee(resetUrl($this->admin), false);

    expect($this->admin->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

it('works on another super admin', function () use ($valid): void {
    $peer = User::factory()->superAdmin()->create();
    $this->actingAs($this->admin)->post(resetUrl($peer), $valid)->assertSessionHasNoErrors();

    expect($peer->fresh()->must_enrol_two_factor)->toBeTrue();
});

it('is not available while viewing as a restaurant', function () use ($valid): void {
    $browser = browser();
    $browser->post(central('login'), ['email' => $this->admin->email, 'password' => 'password']);
    $browser->post(central('two-factor-challenge'), ['code' => otp($this->admin)]);
    $browser->post(central('user/confirm-password'), ['password' => 'password']);
    $browser->post(central("admin/restaurants/{$this->tenant->ulid}/impersonate"), ['reason' => 'Support ticket']);

    $browser->post(resetUrl(staffOf($this->tenant, 'waiter', User::factory()->withTwoFactor()->create())), $valid)->assertForbidden();
});

it('ends every session, remember-me cookie and API token', function (): void {
    $browser = browser();
    $browser->post(central('login'), ['email' => $this->owner->email, 'password' => 'password', 'remember' => 1]);
    $browser->post(central('two-factor-challenge'), ['code' => otp($this->owner)])->assertRedirect('/dashboard');
    $browser->get(central('dashboard/saffron-table'))->assertOk();
    $this->owner->createToken('Phone', ['platform']);

    app(ResetTwoFactor::class)->handle($this->owner, 'Lost phone', $this->admin);

    $browser->get(central('dashboard/saffron-table'))->assertRedirect(central('login'));
    $browser->get(central('dashboard/saffron-table'))->assertRedirect(central('login'));
    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('makes them set it up again at the next sign in', function () use ($valid): void {
    $this->actingAs($this->admin)->post(resetUrl($this->owner), $valid);
    $browser = browser();

    $browser->post(central('login'), ['email' => $this->owner->email, 'password' => 'password'])->assertRedirect('/dashboard');
    $browser->get(central('dashboard/saffron-table'))->assertRedirect(central('account/security'));
    $browser->post(central('user/confirm-password'), ['password' => 'password']);
    $browser->post(central('user/two-factor-authentication'));
    $browser->post(central('user/confirmed-two-factor-authentication'), ['code' => otp($this->owner->fresh())]);
    $browser->get(central('dashboard/saffron-table'))->assertOk();

    expect($this->owner->fresh()->must_enrol_two_factor)->toBeFalse();
});

it('also makes staff enrol again when it is optional for them', function () use ($valid): void {
    $waiter = staffOf($this->tenant, 'waiter', User::factory()->withTwoFactor()->create());
    $this->actingAs($this->admin)->post(resetUrl($waiter), $valid);

    $browser = browser();
    $browser->post(central('login'), ['email' => $waiter->email, 'password' => 'password']);
    $browser->get(central('dashboard/saffron-table'))->assertRedirect(central('account/security'));
});

it('refuses an account without two-factor', function () use ($valid): void {
    $this->actingAs($this->admin)->post(resetUrl(User::factory()->create()), $valid)->assertSessionHasErrors('two_factor');
});

it('is rate limited', function (): void {
    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($this->admin)->post(resetUrl($this->owner), ['reason' => 'Lost phone', 'password' => 'wrong']);
    }

    $this->actingAs($this->admin)->post(resetUrl($this->owner), ['reason' => 'Lost phone', 'password' => 'password'])->assertStatus(429);
});

it('lets an admin find people', function (): void {
    $this->actingAs($this->admin)->get(central('admin/users?search='.urlencode($this->owner->email)))->assertOk()->assertSee($this->owner->email)->assertDontSee($this->admin->email);
    $this->actingAs($this->admin)->get(central('admin/users?search=%25'))->assertOk()->assertDontSee($this->owner->email);
});

it('resets from the command line for the only super admin', function (): void {
    $this->artisan('user:reset-2fa', ['email' => strtoupper($this->admin->email), '--reason' => 'Only admin lost phone'])
        ->expectsConfirmation("Reset two-factor authentication for {$this->admin->name} and sign them out everywhere?", 'yes')
        ->assertSuccessful();

    $log = Activity::query()->where('event', 'two_factor.reset')->sole();
    expect($this->admin->fresh()->must_enrol_two_factor)->toBeTrue()
        ->and($log->causer_id)->toBeNull()
        ->and($log->properties['via'])->toBe('console')
        ->and($log->properties['reason'])->toBe('Only admin lost phone');
    Notification::assertSentTo($this->admin, TwoFactorWasReset::class);
});

it('changes nothing from the command line without a reason, a match or a yes', function (): void {
    $this->artisan('user:reset-2fa', ['email' => $this->admin->email])->assertFailed();
    $this->artisan('user:reset-2fa', ['email' => $this->admin->email, '--reason' => '    '])->assertFailed();
    $this->artisan('user:reset-2fa', ['email' => 'nobody@example.com', '--reason' => 'Lost phone'])->assertFailed();
    $this->artisan('user:reset-2fa', ['email' => $this->admin->email, '--reason' => 'Lost phone'])
        ->expectsConfirmation("Reset two-factor authentication for {$this->admin->name} and sign them out everywhere?", 'no')->assertFailed();

    expect($this->admin->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});
