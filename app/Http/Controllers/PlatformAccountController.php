<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\PlatformSecurity;
use App\Models\User;
use App\Support\Platform\AccessManager;
use App\Support\Settings\PlatformSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Platform invites (signed link + one-time token → set password → two-factor on first visit) and
 * "Log in as" another platform user (needs users.impersonate; never into a Super admin unless you are one).
 */
final class PlatformAccountController extends Controller
{
    private function invited(string $user, string $token): User
    {
        $account = User::query()->where('ulid', $user)->firstOrFail();
        abort_unless($account->invite_token !== null && hash_equals($account->invite_token, hash('sha256', $token)) && $account->invite_accepted_at === null, 410, __('This invitation is no longer valid. Ask for a new one.'));

        return $account;
    }

    public function showInvite(string $user, string $token, PlatformSettings $settings): View
    {
        return view('landing.platform-invite', ['account' => $this->invited($user, $token), 'settings' => $settings]);
    }

    public function acceptInvite(Request $request, string $user, string $token): RedirectResponse
    {
        $account = $this->invited($user, $token);
        $request->validate(['password' => ['required', 'confirmed', PlatformSecurity::passwordRule()]]);

        $account->forceFill([
            'password' => Hash::make((string) $request->input('password')), 'invite_token' => null, 'invite_accepted_at' => now(),
            'email_verified_at' => $account->email_verified_at ?? now(), 'must_change_password' => false, 'deactivated_at' => null,
        ])->save();
        app(AccessManager::class)->log($account, $account, 'user.invite_accepted', $account->email.' accepted the invitation');

        Auth::guard('web')->login($account);
        $request->session()->regenerate();

        // Two-factor setup is enforced by EnsureTwoFactorEnrolled on the first Platform page.
        return redirect()->to(url('admin'));
    }

    public function impersonate(Request $request, string $user): RedirectResponse
    {
        // Logging in as another platform admin is never allowed — it would hand over platform powers.
        // Restaurant owners/staff are impersonated from the tenant's "Sign in as owner" instead.
        abort(403, __('Logging in as another platform admin is not allowed.'));
    }

    public function stopImpersonating(Request $request): RedirectResponse
    {
        $adminId = (int) $request->session()->pull('platform_impersonator');
        $admin = User::query()->find($adminId);
        abort_if($admin === null, 404);

        app(AccessManager::class)->log($admin, $request->user(), 'user.impersonation_ended', $admin->email.' returned from '.$request->user()?->email);
        Auth::guard('web')->login($admin);

        return redirect()->to(url('admin/users'));
    }
}
