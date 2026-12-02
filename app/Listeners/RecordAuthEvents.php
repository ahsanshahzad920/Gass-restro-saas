<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\MembershipStatus;
use App\Models\AuthLog;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlatformAccountNotice;
use App\Notifications\SuspiciousSignIns;
use App\Support\Settings\PlatformSettings;
use App\Support\Settings\TenantSettings;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

/** Writes the sign-in log for platform accounts, and warns owners about repeated failures. */
final class RecordAuthEvents
{
    public const int WINDOW_MINUTES = 15;

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, function (Login $e): void {
            if ($e->guard !== 'web' || ! $e->user instanceof User) {
                return;
            }
            // A platform account signing in from a device and IP it never used before gets an email.
            $device = mb_substr((string) request()->userAgent(), 0, 160) ?: null;
            $known = AuthLog::query()->where('user_id', $e->user->id)->where('event', 'login')->where('device', $device)->where('ip', request()->ip())->exists();
            $first = ! AuthLog::query()->where('user_id', $e->user->id)->where('event', 'login')->exists();
            $this->write('login', $e->user);
            if ($e->user->platformRole() !== null) {
                activity('platform')->causedBy($e->user)->performedOn($e->user)->event('auth.login')->log($e->user->email.' signed in');
            }
            if (! $known && ! $first && $e->user->platformRole() !== null) {
                $e->user->notify(new PlatformAccountNotice('new_device', ['device' => $device, 'ip' => request()->ip(), 'time' => now()->toDayDateTimeString()]));
            }
        });
        $events->listen(Logout::class, fn (Logout $e) => $e->guard === 'web' && $e->user instanceof User ? $this->write('logout', $e->user) : null);
        $events->listen(ValidTwoFactorAuthenticationCodeProvided::class, fn ($e) => $e->user instanceof User ? $this->write('two_factor_passed', $e->user) : null);
        $events->listen(TwoFactorAuthenticationFailed::class, fn ($e) => $e->user instanceof User ? $this->write('two_factor_failed', $e->user) : null);
        $events->listen(Lockout::class, fn (Lockout $e) => $this->write('lockout', null, (string) $e->request->input('email')));
        $events->listen(Failed::class, function (Failed $e): void {
            if ($e->guard !== 'web') {
                return;
            }

            $email = mb_strtolower(trim((string) ($e->credentials['email'] ?? '')));
            $user = $e->user instanceof User ? $e->user : User::query()->where('email', $email)->first();
            $this->write('failed', $user, $email);

            if ($user !== null && $user->platformRole() !== null) {
                activity('platform')->performedOn($user)->event('auth.failed')->log('Failed sign-in for '.$user->email);
                $s = app(PlatformSettings::class);
                $minutes = (int) $s->get('security.lock_minutes', '15');
                $failures = AuthLog::query()->where('user_id', $user->id)->where('event', 'failed')->where('created_at', '>=', now()->subMinutes($minutes))->count();
                if ($failures >= (int) $s->get('security.max_failed_logins', '5')) {
                    $user->forceFill(['locked_until' => now()->addMinutes($minutes)])->save();
                    $this->write('locked', $user);
                    activity('platform')->performedOn($user)->event('user.locked')->log('Locked '.$user->email.' after '.$failures.' failed sign-ins');
                }
            }

            if ($user !== null) {
                $this->warnOwners($user);
            }
        });
    }

    private function write(string $event, ?User $user, ?string $email = null): void
    {
        AuthLog::query()->create([
            'user_id' => $user?->id,
            'email' => $email !== null && $email !== '' ? mb_substr($email, 0, 255) : $user?->email,
            'event' => $event,
            'ip' => request()->ip(),
            'device' => mb_substr((string) request()->userAgent(), 0, 160) ?: null,
            'created_at' => now(),
        ]);
    }

    /** One email per restaurant, at the moment the failures reach that restaurant's threshold. */
    private function warnOwners(User $user): void
    {
        $failures = AuthLog::query()->where('user_id', $user->id)->where('event', 'failed')
            ->where('created_at', '>=', now()->subMinutes(self::WINDOW_MINUTES))->count();

        $tenantIds = Membership::withoutTenancy()->where('user_id', $user->id)->where('status', MembershipStatus::Active)->pluck('tenant_id');

        foreach (Tenant::query()->with('owner')->whereKey($tenantIds)->get() as $tenant) {
            if (! $tenant instanceof Tenant) {
                continue;
            }

            $threshold = (int) $tenant->run(fn () => app(TenantSettings::class)->get('security.failed_login_alert'));

            if ($failures === $threshold && $tenant->owner !== null) {
                $tenant->owner->notify(new SuspiciousSignIns($tenant, $user, $failures, (string) request()->ip()));
            }
        }
    }
}
