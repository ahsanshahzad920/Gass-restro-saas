<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Settings\TenantSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dashboard language: the person's own choice when the restaurant offers it, otherwise the
 * restaurant's default. Filament then sets the page direction (Urdu and Arabic are right to left).
 */
final class SetPanelLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = tenant();
        $user = $request->user();
        $offered = (array) app(TenantSettings::class)->get('locale.content_languages');
        $wanted = $user instanceof User ? $user->locale : null;

        app()->setLocale(in_array($wanted, [...$offered, 'en'], true) ? (string) $wanted : (string) ($tenant->locale ?? config('app.locale')));

        return $next($request);
    }
}
