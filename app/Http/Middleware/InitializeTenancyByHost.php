<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Tenancy\HostResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class InitializeTenancyByHost
{
    public function __construct(private HostResolver $hosts) {}

    public function handle(Request $request, Closure $next): Response
    {
        tenancy()->end();

        $tenant = $this->hosts->isCentral($request->getHost()) ? null : $this->hosts->resolve($request->getHost());

        abort_if($tenant === null, 404);

        tenancy()->initialize($tenant);

        return $next($request);
    }

    public function terminate(): void
    {
        tenancy()->end();
    }
}
