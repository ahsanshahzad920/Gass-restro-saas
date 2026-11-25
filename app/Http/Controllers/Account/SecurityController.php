<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SecurityController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();
        $enrolling = $user->two_factor_secret !== null && $user->two_factor_confirmed_at === null;

        return view('account.security', [
            'user' => $user,
            'required' => $user->requiresTwoFactor(),
            'enabled' => $user->hasEnabledTwoFactorAuthentication(),
            'enrolling' => $enrolling,
            'recentlyConfirmed' => session('status') === 'two-factor-authentication-confirmed' || session('status') === 'recovery-codes-generated',
        ]);
    }
}
