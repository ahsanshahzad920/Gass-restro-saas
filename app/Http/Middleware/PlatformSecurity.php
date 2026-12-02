<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Settings\PlatformSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform panel rules from Platform settings → Security: IP allowlist, sign-out after inactivity and a
 * forced password change. The same class holds the defaults and the password rule used by invites and
 * My account.
 */
final class PlatformSecurity
{
    public const array DEFAULTS = [
        'require_2fa' => '1', 'session_minutes' => '120', 'max_failed' => '5', 'lock_minutes' => '15',
        'password_min' => '12', 'password_mixed' => '1', 'invite_hours' => '72', 'ip_allowlist' => null,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $s = app(PlatformSettings::class);

        $list = trim((string) $s->get('security.ip_allowlist'));
        if ($list !== '' && ! self::ipAllowed((string) $request->ip(), $list)) {
            abort(403, __('The Platform panel cannot be opened from this network.'));
        }

        $user = $request->user();
        if ($user instanceof User) {
            $minutes = (int) $s->get('security.session_minutes', '120');
            $seen = (int) $request->session()->get('platform_seen', time());
            if ($minutes > 0 && time() - $seen > $minutes * 60) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();

                return redirect()->route('platform.login')->with('notice', __('You were signed out after :n minutes without activity.', ['n' => $minutes]));
            }
            $request->session()->put('platform_seen', time());

            // Someone without the dashboard lands on their own account page instead of a 403.
            if ($request->is('admin') && ! $user->canPlatform('dashboard.access')) {
                return redirect()->to(url('admin/my-account'));
            }

            if ($user->must_change_password && ! $request->routeIs('filament.platform.pages.my-account', 'filament.platform.auth.logout', 'livewire.*')) {
                return redirect()->route('filament.platform.pages.my-account')->with('notice', __('Choose a new password to continue.'));
            }
        }

        return $next($request);
    }

    public static function ipAllowed(string $ip, string $list): bool
    {
        $ranges = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $list) ?: [])));

        return $ranges === [] || IpUtils::checkIp($ip, $ranges);
    }

    public static function passwordRule(): Password
    {
        $s = app(PlatformSettings::class);
        $rule = Password::min(max(12, (int) $s->get('security.password_min', '12')));

        return $s->get('security.password_mixed', '1') === '0' ? $rule->letters()->numbers() : $rule->mixedCase()->numbers();
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function defaults(array $state): array
    {
        foreach (self::DEFAULTS as $k => $v) {
            $state[$k] ??= $v;
        }
        $state['require_2fa'] = $state['require_2fa'] !== '0';
        $state['password_mixed'] = $state['password_mixed'] !== '0';

        return $state;
    }
}
