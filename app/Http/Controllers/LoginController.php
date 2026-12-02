<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Settings\PlatformSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * "Log in" from the landing page: restaurant owners and staff find their restaurant by its web address;
 * platform staff go through /admin/login. Both end on the one sign-in page (with two-factor).
 */
final class LoginController extends Controller
{
    public function finder(PlatformSettings $settings): View|RedirectResponse
    {
        if (auth()->check()) {
            return redirect()->route('dashboard');
        }

        return view('landing.login-finder', ['settings' => $settings]);
    }

    public function find(Request $request): RedirectResponse
    {
        $domain = (string) config('dinein.central_domain');
        $address = Str::lower(trim((string) $request->validate(['address' => ['required', 'string', 'max:255']])['address']));
        $slug = Str::before(Str::after(Str::after($address, '://'), 'www.'), '.'.$domain);
        $slug = Str::before($slug, '/');

        $tenant = Tenant::query()->where('slug', $slug)->first()
            ?? Tenant::query()->find(Domain::withoutTenancy()->where('domain', Str::before(Str::after($address, '://'), '/'))->value('tenant_id'));

        if ($tenant === null) {
            return back()->withInput()->withErrors(['address' => __('We could not find a restaurant at that address.')]);
        }

        $request->session()->put('url.intended', url('manage/'.$tenant->slug));

        return redirect()->route('login')->with('notice', __('Sign in to :restaurant.', ['restaurant' => $tenant->name]));
    }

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
