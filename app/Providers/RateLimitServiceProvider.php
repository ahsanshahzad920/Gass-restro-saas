<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class RateLimitServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Two limits where an account is named: one stops guessing against a single account, the
        // other stops one address from trying many accounts.
        // Website menu concierge: 20 questions per IP per hour, per restaurant.
        RateLimiter::for('assistant', fn (Request $r): array => [
            Limit::perMinute(10)->by('assistant:m:'.tenant()?->getTenantKey().':'.$r->ip()),
            Limit::perHour(120)->by('assistant:h:'.tenant()?->getTenantKey().':'.$r->ip()),
        ]);
        RateLimiter::for('concierge', fn (Request $r): Limit => Limit::perHour(20)->by('concierge:'.tenant()?->getTenantKey().':'.$r->ip()));

        RateLimiter::for('login', fn (Request $r): array => [
            Limit::perMinute(5)->by('login:'.$this->account($r)),
            Limit::perMinute(20)->by('login-ip:'.$r->ip()),
        ]);

        RateLimiter::for('register', fn (Request $r): array => [
            Limit::perMinute(5)->by('register:'.$r->ip()),
            Limit::perDay(20)->by('register-day:'.$r->ip()),
        ]);

        RateLimiter::for('password-reset', fn (Request $r): array => [
            Limit::perMinutes(10, 3)->by('reset:'.$this->scope($r).Str::lower((string) $r->input('email'))),
            Limit::perMinute(10)->by('reset-ip:'.$r->ip()),
        ]);

        RateLimiter::for('two-factor', fn (Request $r): array => [
            Limit::perMinute(5)->by('2fa:'.($r->session()->get('login.id') ?? $r->user()?->getAuthIdentifier() ?? $r->ip())),
            Limit::perMinute(20)->by('2fa-ip:'.$r->ip()),
        ]);

        // One-time codes and links sent by email or SMS.
        RateLimiter::for('otp', fn (Request $r): array => [
            Limit::perMinute(2)->by('otp:'.$this->actor($r)),
            Limit::perHour(10)->by('otp-hour:'.$this->actor($r)),
        ]);

        RateLimiter::for('checkout', fn (Request $r): array => [
            Limit::perMinute(6)->by('checkout:'.$this->scope($r).$this->actor($r)),
            Limit::perMinute(300)->by('checkout-site:'.$this->scope($r)),
        ]);

        RateLimiter::for('api', fn (Request $r): Limit => Limit::perMinute(90)->by('api:'.$this->scope($r).$this->actor($r)));

        RateLimiter::for('invitation', fn (Request $r): Limit => Limit::perMinute(10)->by('invite:'.$r->ip()));

        RateLimiter::for('invite-send', fn (Request $r): Limit => Limit::perHour(30)->by('invite-send:'.$this->actor($r)));

        RateLimiter::for('domain-check', fn (Request $r): Limit => Limit::perMinute(6)->by('domain:'.$this->actor($r)));

        RateLimiter::for('tls-check', fn (Request $r): Limit => Limit::perMinute(600)->by('tls:'.$r->ip()));
    }

    /** Keeps a limit at one restaurant from affecting another. */
    private function scope(Request $request): string
    {
        return Str::lower($request->getHost()).':';
    }

    private function account(Request $request): string
    {
        return $this->scope($request).Str::transliterate(Str::lower((string) $request->input('email'))).'|'.$request->ip();
    }

    private function actor(Request $request): string
    {
        $user = $request->user() ?? $request->user('customer');

        return $user === null ? 'ip:'.$request->ip() : $user::class.':'.$user->getAuthIdentifier();
    }
}
