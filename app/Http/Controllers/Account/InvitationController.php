<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Actions\Staff\AcceptInvitation;
use App\Http\Controllers\Controller;
use App\Models\StaffInvitation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/** The route is signed. The token is checked as well, so a replaced link stops working at once. */
class InvitationController extends Controller
{
    public function show(Request $request, int $invitation): View|RedirectResponse
    {
        $found = $this->find($request, $invitation);

        if ($found === null) {
            return view('auth.invitation-invalid');
        }

        $existing = User::query()->where('email', $found->email)->exists();

        // An existing account must sign in: holding the link alone never opens it.
        if ($existing && ! Auth::check()) {
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('login')->with('notice', __('Sign in as :email to accept the invitation.', ['email' => $found->email]));
        }

        return view('auth.invitation', [
            'invitation' => $found,
            'existing' => $existing,
            'mismatch' => Auth::check() && Auth::user()->email !== $found->email,
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, int $invitation, AcceptInvitation $accept): RedirectResponse
    {
        $found = $this->find($request, $invitation);
        abort_if($found === null, 410);

        $user = $request->user();

        if ($user === null) {
            abort_if(User::query()->where('email', $found->email)->exists(), 403);

            $data = $request->validate([
                'name' => ['required', 'string', 'max:120'],
                'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            ]);

            $user = DB::transaction(function () use ($data, $found, $accept): User {
                // The link was delivered to this address, which proves it.
                $user = (new User)->forceFill($data + ['email' => $found->email, 'email_verified_at' => now()]);
                $user->save();
                $accept->handle($found, $user);

                return $user;
            });

            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        } else {
            abort_unless($user->email === $found->email, 403);
            $accept->handle($found, $user);
        }

        return redirect()->route('panel.home', $found->tenant->slug)
            ->with('notice', __('Welcome to :restaurant.', ['restaurant' => $found->tenant->name]));
    }

    private function find(Request $request, int $id): ?StaffInvitation
    {
        $invitation = StaffInvitation::withoutTenancy()->with('tenant')->find($id);

        return $invitation !== null
            && $invitation->isOpen()
            && $invitation->tenant->status->allowsDashboard()
            && hash_equals($invitation->token_hash, hash('sha256', (string) $request->query('token')))
                ? $invitation
                : null;
    }
}
