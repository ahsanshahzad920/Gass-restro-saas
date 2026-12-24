<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Actions\Customers\CustomerPasswords;
use App\Actions\Customers\RegisterCustomer;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Notifications\CustomerVerifyEmail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class CustomerAuthController extends Controller
{
    public function showLogin(): View
    {
        return view('tenant.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        $credentials = [
            'email' => Str::lower($data['email']),
            'password' => $data['password'],
            // Guests share the table but have no password, and may repeat an email.
            'account' => fn ($query) => $query->whereNotNull('password')->where('is_blocked', false),
        ];

        if (! Auth::guard('customer')->attempt($credentials, $request->boolean('remember'))) {
            // A staff/admin account (in the users table, not customers) can't use the storefront login —
            // point them to the back office instead of a generic "credentials don't match".
            if (\App\Models\User::query()->where('email', Str::lower($data['email']))->exists()) {
                return back()->withInput($request->only('email'))->with('staff_login_url', $this->backOfficeLoginUrl());
            }

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('tenant.account', absolute: false));
    }

    /** The staff/back-office sign-in page on the central domain. */
    private function backOfficeLoginUrl(): string
    {
        $port = config('dinein.port');

        return config('dinein.scheme').'://'.config('dinein.central_domain').($port ? ':'.$port : '').'/login';
    }

    public function showRegister(): View
    {
        return view('tenant.auth.register');
    }

    public function register(Request $request, RegisterCustomer $register): RedirectResponse
    {
        $request->merge(['email' => Str::lower((string) $request->input('email'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ]);

        $customer = $register->handle($data + ['accepts_marketing' => $request->boolean('accepts_marketing')]);

        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        return redirect()->route('tenant.account');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('tenant.home');
    }

    public function showForgot(): View
    {
        return view('tenant.auth.forgot-password');
    }

    public function sendResetLink(Request $request, CustomerPasswords $passwords): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $passwords->sendLink($data['email']);

        return back()->with('notice', __('If an account exists for that email, we sent a link to reset the password.'));
    }

    public function showReset(Request $request, string $token): View
    {
        return view('tenant.auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function reset(Request $request, CustomerPasswords $passwords): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ]);

        if (! $passwords->reset($data['email'], $data['token'], $data['password'])) {
            throw ValidationException::withMessages(['email' => __('This link is no longer valid. Ask for a new one.')]);
        }

        return redirect()->route('tenant.login')->with('notice', __('Your password was changed. Sign in to continue.'));
    }

    public function account(): View
    {
        return view('tenant.account', ['customer' => Auth::guard('customer')->user()]);
    }

    public function verify(Request $request, string $customer, string $hash): RedirectResponse
    {
        $found = Customer::query()->where('ulid', $customer)->firstOrFail();
        abort_unless(hash_equals(sha1((string) $found->email), $hash), 403);

        if ($found->email_verified_at === null) {
            $found->forceFill(['email_verified_at' => now()])->save();
        }

        return redirect()->route('tenant.account')->with('notice', __('Your email is confirmed.'));
    }

    public function resendVerification(Request $request): RedirectResponse
    {
        $customer = Auth::guard('customer')->user();

        if ($customer instanceof Customer && $customer->email_verified_at === null) {
            $customer->notify(new CustomerVerifyEmail(tenant()->name, $customer->verificationUrl()));
        }

        return back()->with('notice', __('We sent you a new link.'));
    }
}
