<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Security\ResetTwoFactor;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));

        return view('admin.users', [
            'search' => $search,
            'users' => User::query()
                ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                    ->where('email', 'like', addcslashes($search, '%_\\').'%')
                    ->orWhere('name', 'like', '%'.addcslashes($search, '%_\\').'%')))
                ->orderBy('name')->paginate(25)->withQueryString(),
        ]);
    }

    public function show(Request $request, User $user): View
    {
        return view('admin.user', [
            'account' => $user,
            'isSelf' => $user->is($request->user()),
            'activities' => Activity::query()->with('causer')->where('log_name', 'security')
                ->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id)->latest('id')->limit(20)->get(),
        ]);
    }

    public function resetTwoFactor(Request $request, User $user, ResetTwoFactor $reset): RedirectResponse
    {
        // Otherwise a hijacked admin session could replace the second factor protecting it.
        abort_if($user->is($request->user()), 403, __('You cannot reset your own two-factor authentication.'));

        $data = $request->validateWithBag('resetTwoFactor', [
            'reason' => ['required', 'string', 'min:5', 'max:255'],
            'password' => ['required', 'current_password:web'],
        ]);

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return back()->withErrors(['two_factor' => __('Two-factor authentication is not set up on this account.')]);
        }

        $reset->handle($user, $data['reason'], $request->user());

        return back()->with('notice', __('Reset. :name was signed out and will set it up again at the next sign in.', ['name' => $user->name]));
    }
}
