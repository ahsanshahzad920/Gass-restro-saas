<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

/**
 * Signs a demo person in for the browser tests. The route only exists in the local or testing
 * environment AND when DINEIN_BROWSER_LOGIN is set, which only the Playwright server does.
 */
final class BrowserTestLoginController
{
    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless(app()->environment('local', 'testing') && config('dinein.browser_login') === true, 404);

        $user = User::query()->where('email', (string) $request->query('email'))->firstOrFail();

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            $user->forceFill([
                'two_factor_secret' => Fortify::currentEncrypter()->encrypt(app(Google2FA::class)->generateSecretKey()),
                'two_factor_confirmed_at' => now(),
            ])->save();
        }

        $user->forceFill(['locale' => (string) $request->query('locale', 'en')])->save();
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->to((string) $request->query('to', '/'));
    }
}
