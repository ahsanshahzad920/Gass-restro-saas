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
        $admin = $request->user();
        $target = User::query()->where('ulid', $user)->firstOrFail();
        abort_unless($admin instanceof User && $admin->canPlatform('users.impersonate'), 403, __('You do not have permission to log in as other users.'));
        abort_if($target->is($admin) || $target->deactivated_at !== null || $target->platformRole() === null, 422);
        abort_if($target->isSuperAdmin() && ! $admin->isSuperAdmin(), 403, __('Only a Super admin can log in as a Super admin.'));
        abort_if($request->session()->has('platform_impersonator'), 422, __('Return to your own account first.'));

        app(AccessManager::class)->log($admin, $target, 'user.impersonation_started', $admin->email.' logged in as '.$target->email);
        Auth::guard('web')->login($target);
        $request->session()->put('platform_impersonator', $admin->id);
        $request->session()->put('platform_seen', time());

        return redirect()->to(url('admin'));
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
