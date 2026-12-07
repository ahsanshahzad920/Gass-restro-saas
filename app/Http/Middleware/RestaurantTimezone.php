<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Branches\LocalTime;
use Closure;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Restaurant back office: every date/time column, entry and picker shows in the restaurant's timezone, not UTC. */
final class RestaurantTimezone
{
    public function handle(Request $request, Closure $next): Response
    {
        FilamentTimezone::set(LocalTime::zone());

        return $next($request);
    }
}
