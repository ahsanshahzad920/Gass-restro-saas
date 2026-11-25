<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs a customer out when blocked, or when their password changed in another session. */
final class EnsureCustomerSessionIsCurrent
{
    private const string KEY = 'customer_password';

    public function handle(Request $request, Closure $next): Response
    {
        $customer = Auth::guard('customer')->user();

        if ($customer instanceof Customer) {
            $fingerprint = hash_hmac('sha256', (string) $customer->password, (string) config('app.key'));
            $stored = $request->session()->get(self::KEY);

            if ($customer->is_blocked || ($stored !== null && ! hash_equals($stored, $fingerprint))) {
                Auth::guard('customer')->logoutCurrentDevice();
                $request->session()->invalidate();

                return redirect()->route('tenant.login');
            }

            $request->session()->put(self::KEY, $fingerprint);
        }

        $response = $next($request);

        // Signing out, or in as someone else, must not leave the old fingerprint behind.
        $current = Auth::guard('customer')->user();

        if ($current instanceof Customer) {
            $request->session()->put(self::KEY, hash_hmac('sha256', (string) $current->password, (string) config('app.key')));
        } else {
            $request->session()->forget(self::KEY);
        }

        return $response;
    }
}
