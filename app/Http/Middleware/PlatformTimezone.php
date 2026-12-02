<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\UserTime;
use Closure;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Every Platform panel date/time column, picker and entry shows in the signed-in person's timezone. */
final class PlatformTimezone
{
    public function handle(Request $request, Closure $next): Response
    {
        FilamentTimezone::set(UserTime::zone());

        return $next($request);
    }
}
