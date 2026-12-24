<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lets a restaurant's staff (owner, manager, cashier, waiter, kitchen) sign in from the restaurant's own
 * domain — its subdomain or a custom domain. The back office itself lives on the central domain, so after
 * the credentials check we hand off with a short-lived signed URL; nothing is stored on the tenant host.
 */
class StaffLoginController extends Controller
{
    public function show(): View
    {
        return view('tenant.auth.staff-login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', Str::lower($data['email']))->first();

        // One generic message whether the account is unknown, the password is wrong, or the person is not a
        // member of this restaurant — it must never reveal which, nor that staff accounts exist elsewhere.
        $deny = static fn () => throw ValidationException::withMessages([
            'email' => __('These details do not match a team member for this restaurant.'),
        ]);

        if ($user === null || ! Hash::check($data['password'], (string) $user->password)) {
            $deny();
        }

        $isMember = Membership::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', tenant()->getTenantKey())
            ->where('status', MembershipStatus::Active)
            ->exists();

        if (! $isMember) {
            $deny();
        }

        // The back office runs on the central domain. Hand the person over with a 60-second signed URL that
        // carries only their id and this restaurant; the central side re-checks membership before signing in.
        $url = URL::temporarySignedRoute('back-office.sso', now()->addSeconds(60), [
            'user' => $user->id,
            'tenant' => tenant()->slug,
        ]);

        return redirect()->away($url);
    }
}
