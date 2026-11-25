<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

it('limits sensitive routes', function (string $path, array $data, int $allowed): void {
    for ($i = 0; $i < $allowed; $i++) {
        expect($this->post(central($path), $data)->status())->not->toBe(429);
    }

    $this->post(central($path), $data)->assertStatus(429);
})->with([
    'login' => ['login', ['email' => 'a@example.com', 'password' => 'wrong'], 5],
    'register' => ['register', ['email' => 'bad'], 5],
    'password reset' => ['forgot-password', ['email' => 'a@example.com'], 3],
    'two-factor' => ['two-factor-challenge', ['code' => '000000'], 5],
    'api login' => ['api/v1/auth/tokens', ['email' => 'a@example.com', 'password' => 'wrong'], 5],
]);

it('limits one address trying many accounts', function (): void {
    for ($i = 0; $i < 20; $i++) {
        $this->post(central('login'), ['email' => "user{$i}@example.com", 'password' => 'wrong']);
    }

    $this->post(central('login'), ['email' => 'user99@example.com', 'password' => 'wrong'])->assertStatus(429);
});

it('limits verification mail', function (): void {
    $user = User::factory()->unverified()->create();

    foreach ([302, 302, 429] as $status) {
        $this->actingAs($user)->post(central('email/verification-notification'))->assertStatus($status);
    }
});

it('limits customer login per restaurant', function (): void {
    $a = restaurant('saffron-table');
    $b = restaurant('harbour-grill');
    $data = ['email' => 'a@example.com', 'password' => 'wrong'];

    for ($i = 0; $i < 5; $i++) {
        $this->post(site($a, 'login'), $data);
    }

    $this->post(site($a, 'login'), $data)->assertStatus(429);
    $this->post(site($b, 'login'), $data)->assertStatus(302);
});

it('defines limits for checkout and one-time codes, separate per restaurant', function (): void {
    $key = fn (string $name, string $host): string => RateLimiter::limiter($name)(Request::create("http://{$host}/"))[0]->key;

    expect($key('checkout', 'a.test'))->not->toBe($key('checkout', 'b.test'))
        ->and(RateLimiter::limiter('otp'))->not->toBeNull();
});
