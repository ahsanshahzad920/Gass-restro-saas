<?php

declare(strict_types=1);

use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function (): void {
    $this->a = restaurant('saffron-table');
    $this->b = restaurant('harbour-grill');
});

function customerToken($tenant): string
{
    $token = test()->postJson(site($tenant, 'api/v1/customer/tokens'), ['email' => 'diner@example.com', 'password' => 'long-password-1', 'device_name' => 'Phone'])
        ->assertCreated()->json('token');
    Auth::forgetGuards();

    return $token;
}

it('issues customer tokens that work only at their restaurant', function (): void {
    customerOf($this->a);
    $token = customerToken($this->a);

    expect(PersonalAccessToken::query()->sole()->tenant_id)->toBe($this->a->id);

    $this->withToken($token)->getJson(site($this->a, 'api/v1/customer/me'))->assertOk()->assertJsonPath('data.email', 'diner@example.com');
    Auth::forgetGuards();
    $this->withToken($token)->getJson(site($this->b, 'api/v1/customer/me'))->assertUnauthorized();
    Auth::forgetGuards();
    $this->withToken($token)->getJson(central('api/v1/me'))->assertUnauthorized();
});

it('issues platform tokens that do not work at restaurants', function (): void {
    $user = User::factory()->create();
    $token = $this->postJson(central('api/v1/auth/tokens'), ['email' => $user->email, 'password' => 'password', 'device_name' => 'Laptop'])->assertCreated()->json('token');

    Auth::forgetGuards();
    $this->withToken($token)->getJson(central('api/v1/me'))->assertOk()->assertJsonPath('data.email', $user->email);
    Auth::forgetGuards();
    $this->withToken($token)->getJson(site($this->a, 'api/v1/customer/me'))->assertUnauthorized();
});

it('enforces two-factor on platform tokens', function (): void {
    $owner = $this->a->owner;
    $data = ['email' => $owner->email, 'password' => 'password', 'device_name' => 'Laptop'];

    $this->postJson(central('api/v1/auth/tokens'), $data)->assertJsonValidationErrors('code');
    $this->postJson(central('api/v1/auth/tokens'), $data + ['code' => otp($owner)])->assertCreated();

    $bare = restaurant('third-place', owner: User::factory()->create())->owner;
    $this->postJson(central('api/v1/auth/tokens'), ['email' => $bare->email] + $data)->assertForbidden();
});

it('never authenticates the API with a browser session', function (): void {
    $browser = browser();
    $customer = customerOf($this->a);
    $browser->post(site($this->a, 'login'), ['email' => $customer->email, 'password' => 'long-password-1']);

    $browser->get(site($this->a, 'api/v1/customer/me'))->assertUnauthorized();
});

it('revokes a token', function (): void {
    customerOf($this->a);
    $token = customerToken($this->a);

    $this->withToken($token)->deleteJson(site($this->a, 'api/v1/customer/tokens/current'))->assertNoContent();
    Auth::forgetGuards();
    $this->withToken($token)->getJson(site($this->a, 'api/v1/customer/me'))->assertUnauthorized();
});
