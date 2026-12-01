<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Filament\Restaurant\Concerns\Translatable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Public pages speak one of the restaurant's content languages: ?lang= chooses it, the session keeps it. */
final class SetSiteLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        if (tenant() !== null) {
            $offered = Translatable::languages();
            $wanted = $request->query('lang', $request->session()->get('site.locale'));

            if (is_string($wanted) && in_array($wanted, $offered, true)) {
                $request->session()->put('site.locale', $wanted);
                app()->setLocale($wanted);
            } else {
                app()->setLocale($offered[0] ?? (string) config('app.locale'));
            }
        }

        return $next($request);
    }
}
