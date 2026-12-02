<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Settings\PlatformSettings;
use App\Support\Tenancy\Impersonation;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform settings → Maintenance. "landing": the landing page, blog and sign-up show a maintenance page
 * (signed-in platform staff still see the site). "tenant": restaurant back offices are closed during the
 * scheduled window (platform staff impersonating still get in).
 */
final class MaintenanceWindows
{
    public function handle(Request $request, Closure $next, string $area = 'landing'): Response
    {
        $s = app(PlatformSettings::class);
        $user = $request->user();
        $staff = $user instanceof User && $user->platformRole() !== null;

        if ($area === 'landing' && $s->get('maintenance.landing') === '1' && ! $staff) {
            return response()->view('landing.maintenance', ['message' => $s->get('maintenance.landing_message'), 'settings' => $s], 503);
        }

        if ($area === 'tenant' && ($from = $s->get('maintenance.tenant_from')) && ($until = $s->get('maintenance.tenant_until'))
            && now()->between(CarbonImmutable::parse($from), CarbonImmutable::parse($until)) && ! $staff && ! app(Impersonation::class)->active()) {
            return response()->view('landing.maintenance', ['message' => $s->get('maintenance.tenant_message') ?: __('Scheduled maintenance until :t.', ['t' => CarbonImmutable::parse($until)->toDayDateTimeString()]), 'settings' => $s], 503);
        }

        return $next($request);
    }
}
