<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Tenancy\HostResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Platform routes answer on the central domain only, and always start without a restaurant. */
final readonly class EnsureCentralContext
{
    public function __construct(private HostResolver $hosts) {}

    public function handle(Request $request, Closure $next): Response
    {
        tenancy()->end();

        abort_unless($this->hosts->isCentral($request->getHost()), 404);

        return $next($request);
    }
}
