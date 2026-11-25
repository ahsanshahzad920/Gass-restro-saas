<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlatformResetPassword;
use App\Notifications\PlatformVerifyEmail;
use Illuminate\Support\Facades\Notification;

it('signs up an owner with a complete restaurant', function (): void {
    Notification::fake();

    $this->post(central('register'), [
        'name' => 'Amira Khan', 'email' => 'Amira@Example.com', 'password' => 'long-password-1', 'password_confirmation' => 'long-password-1',
        'restaurant_name' => 'Amira Kitchen', 'slug' => 'amira-kitchen', 'terms' => '1',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $user = User::query()->where('email', 'amira@example.com')->sole();
    $tenant = Tenant::query()->where('slug', 'amira-kitchen')->sole();

    expect($tenant->owner_id)->toBe($user->id)->and($tenant->status->value)->toBe('pending');
    $this->assertAuthenticatedAs($user, 'web');
    Notification::assertSentTo($user, PlatformVerifyEmail::class);

    $tenant->run(function () use ($user, $tenant): void {
        expect($tenant->branches()->where('is_default', true)->count())->toBe(1)
            ->and($user->fresh()->hasRole('owner'))->toBeTrue()
            ->and($user->fresh()->can('billing.manage'))->toBeTrue();
    });
});

it('rejects web addresses that are reserved, taken or malformed', function (string $slug): void {
    restaurant('taken-name');

    $this->post(central('register'), [
        'name' => 'A', 'email' => 'a@example.com', 'password' => 'long-password-1', 'password_confirmation' => 'long-password-1',
        'restaurant_name' => 'A', 'slug' => $slug, 'terms' => '1',
    ])->assertSessionHasErrors('slug');

    expect(User::query()->where('email', 'a@example.com')->exists())->toBeFalse();
})->with(['www', 'admin', 'API', 'app', 'mail', 'billing', 'sites', 'dine-in', 'taken-name', 'ab', '-edge', 'edge-', 'two--hyphens', 'has.dot', 'has space', 'ünïcode']);

it('signs in and out on the platform', function (): void {
    $user = User::factory()->create();
    $browser = browser();

    $browser->post(central('login'), ['email' => strtoupper($user->email), 'password' => 'password'])->assertRedirect('/dashboard');
    $browser->get(central('dashboard'))->assertOk();
    $browser->post(central('logout'))->assertRedirect();
    $browser->get(central('dashboard'))->assertRedirect(central('login'));

    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('refuses wrong passwords and deactivated accounts with the same message', function (): void {
    $user = User::factory()->create();
    $gone = User::factory()->create(['deactivated_at' => now()]);

    foreach ([[$user->email, 'wrong'], [$gone->email, 'password'], ['nobody@example.com', 'password']] as [$email, $password]) {
        $this->post(central('login'), ['email' => $email, 'password' => $password])->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->assertGuest('web');
    }
});

it('ends the session of a user deactivated while signed in', function (): void {
    $user = User::factory()->create();
    $browser = browser();
    $browser->post(central('login'), ['email' => $user->email, 'password' => 'password']);
    $user->forceFill(['deactivated_at' => now()])->save();

    $browser->get(central('dashboard'))->assertRedirect(central('login'));
    $browser->get(central('login'))->assertOk();
});

it('resets a password by email and signs out other sessions', function (): void {
    Notification::fake();
    $user = User::factory()->create();
    $browser = browser();
    $browser->post(central('login'), ['email' => $user->email, 'password' => 'password']);

    $other = browser();
    $other->post(central('forgot-password'), ['email' => $user->email]);
    $token = null;
    Notification::assertSentTo($user, PlatformResetPassword::class, function ($notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });
    $other->post(central('reset-password'), ['token' => $token, 'email' => $user->email, 'password' => 'brand-new-pass-9', 'password_confirmation' => 'brand-new-pass-9'])
        ->assertSessionHasNoErrors();

    $browser->get(central('dashboard'))->assertRedirect(central('login'));
});

it('does not serve platform routes on a restaurant host', function (string $path): void {
    $tenant = restaurant();
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)->get(site($tenant, $path))->assertNotFound();
})->with(['admin', 'dashboard', 'account/security', 'dashboard/saffron-table', 'two-factor-challenge']);
