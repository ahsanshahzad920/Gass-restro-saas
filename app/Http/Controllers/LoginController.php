<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Settings\PlatformSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Platform staff sign in through /admin/login, which leads to the one sign-in page (/login, with two-factor).
 */
final class LoginController extends Controller
{
    public function platform(Request $request, PlatformSettings $settings): View|RedirectResponse
    {
        $user = $request->user();
        if ($user === null) {
            $request->session()->put('url.intended', url('admin'));

            return redirect()->route('login')->with('notice', $request->session()->get('notice') ?? __('Sign in with your platform account.'));
        }

        if ($user instanceof User && $user->platformRole() !== null) {
            return redirect()->to(url('admin'));
        }

        return view('landing.platform-login', ['settings' => $settings]);
    }
}
