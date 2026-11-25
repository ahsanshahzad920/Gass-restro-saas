<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use App\Notifications\CustomerResetPassword;
use App\Notifications\CustomerVerifyEmail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->a = restaurant('saffron-table');
    $this->b = restaurant('harbour-grill');
});

it('registers the same email at two restaurants separately', function (): void {
    Notification::fake();

    foreach ([$this->a, $this->b] as $tenant) {
        browser()->post(site($tenant, 'register'), [
            'name' => 'Sam', 'email' => 'Sam@Example.com', 'password' => 'long-password-1', 'password_confirmation' => 'long-password-1',
        ])->assertRedirect(site($tenant, 'account'));
    }

    expect(Customer::withoutTenancy()->where('email', 'sam@example.com')->pluck('tenant_id')->all())->toBe([$this->a->id, $this->b->id]);

    browser()->post(site($this->a, 'register'), [
        'name' => 'Sam', 'email' => 'sam@example.com', 'password' => 'long-password-1', 'password_confirmation' => 'long-password-1',
    ])->assertSessionHasErrors('email');
});

it('signs in only where the account exists', function (): void {
    customerOf($this->a);
    $credentials = ['email' => 'diner@example.com', 'password' => 'long-password-1'];

    $browser = browser();
    $browser->post(site($this->b, 'login'), $credentials)->assertSessionHasErrors('email');
    $browser->post(site($this->a, 'login'), $credentials)->assertRedirect('/account');
    $browser->get(site($this->a, 'account'))->assertOk()->assertSee('diner@example.com');
    $browser->get(site($this->b, 'account'))->assertRedirect(site($this->b, 'login'));
});

it('never signs in guests or blocked customers', function (): void {
    $this->a->run(fn () => Customer::factory()->create(['email' => 'guest@example.com']));
    customerOf($this->a, 'blocked@example.com')->forceFill(['is_blocked' => true])->save();

    foreach (['guest@example.com' => '', 'blocked@example.com' => 'long-password-1'] as $email => $password) {
        browser()->post(site($this->a, 'login'), compact('email', 'password'))->assertSessionHasErrors();
    }
});

it('does not accept platform users on a restaurant or customers on the platform', function (): void {
    $user = User::factory()->create();
    customerOf($this->a);

    browser()->post(site($this->a, 'login'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    browser()->post(central('login'), ['email' => 'diner@example.com', 'password' => 'long-password-1'])->assertSessionHasErrors('email');
});

it('signs out a customer who is blocked while signed in', function (): void {
    $customer = customerOf($this->a);
    $browser = browser();
    $browser->post(site($this->a, 'login'), ['email' => 'diner@example.com', 'password' => 'long-password-1']);
    $customer->forceFill(['is_blocked' => true])->save();

    $browser->get(site($this->a, 'account'))->assertRedirect(site($this->a, 'login'));
});

it('resets a password only at the restaurant it was asked for', function (): void {
    Notification::fake();
    $customer = customerOf($this->a);
    customerOf($this->b);
    $signedIn = browser();
    $signedIn->post(site($this->a, 'login'), ['email' => 'diner@example.com', 'password' => 'long-password-1']);

    browser()->post(site($this->a, 'forgot-password'), ['email' => 'diner@example.com'])->assertSessionHasNoErrors();

    $url = null;
    Notification::assertSentTo($customer, CustomerResetPassword::class, function ($notification) use (&$url): bool {
        $url = $notification->url;

        return true;
    });
    expect($url)->toStartWith(site($this->a, 'reset-password/'));
    $token = basename((string) parse_url($url, PHP_URL_PATH));
    $data = ['token' => $token, 'email' => 'diner@example.com', 'password' => 'brand-new-pass-9', 'password_confirmation' => 'brand-new-pass-9'];

    browser()->post(site($this->b, 'reset-password'), $data)->assertSessionHasErrors('email');
    browser()->post(site($this->a, 'reset-password'), $data)->assertRedirect(site($this->a, 'login'));
    browser()->post(site($this->a, 'reset-password'), $data)->assertSessionHasErrors('email');

    // The session opened with the old password is over.
    $signedIn->get(site($this->a, 'account'))->assertRedirect(site($this->a, 'login'));
    browser()->post(site($this->a, 'login'), ['email' => 'diner@example.com', 'password' => 'brand-new-pass-9'])->assertRedirect('/account');
});

it('expires reset links', function (): void {
    Notification::fake();
    $customer = customerOf($this->a);
    browser()->post(site($this->a, 'forgot-password'), ['email' => 'diner@example.com']);
    $url = '';
    Notification::assertSentTo($customer, CustomerResetPassword::class, function ($n) use (&$url): bool {
        $url = $n->url;

        return true;
    });
    $this->travel(61)->minutes();

    browser()->post(site($this->a, 'reset-password'), [
        'token' => basename((string) parse_url($url, PHP_URL_PATH)), 'email' => 'diner@example.com',
        'password' => 'brand-new-pass-9', 'password_confirmation' => 'brand-new-pass-9',
    ])->assertSessionHasErrors('email');
});

it('answers the same for unknown emails', function (): void {
    Notification::fake();
    browser()->post(site($this->a, 'forgot-password'), ['email' => 'nobody@example.com'])->assertSessionHasNoErrors()->assertSessionHas('notice');
    Notification::assertNothingSent();
});

it('confirms an email only at its own restaurant', function (): void {
    Notification::fake();
    browser()->post(site($this->a, 'register'), ['name' => 'Sam', 'email' => 'sam@example.com', 'password' => 'long-password-1', 'password_confirmation' => 'long-password-1']);
    $customer = Customer::withoutTenancy()->where('email', 'sam@example.com')->sole();
    $url = '';
    Notification::assertSentTo($customer, CustomerVerifyEmail::class, function ($n) use (&$url): bool {
        $url = $n->url;

        return true;
    });

    browser()->get(str_replace($this->a->subdomain(), $this->b->subdomain(), $url))->assertNotFound();
    browser()->get($url.'x')->assertForbidden();
    expect(Customer::withoutTenancy()->find($customer->id)->email_verified_at)->toBeNull();

    browser()->get($url)->assertRedirect(site($this->a, 'account'));
    expect(Customer::withoutTenancy()->find($customer->id)->email_verified_at)->not->toBeNull();
});
