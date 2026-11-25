<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Tenancy\HostResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Asked by the edge server before it requests a certificate. See docs/CUSTOM-DOMAINS.md. */
class TlsCheckController extends Controller
{
    public function __invoke(Request $request, HostResolver $hosts): Response
    {
        $secret = (string) config('dinein.tls_ask_token');
        abort_unless($secret !== '' && hash_equals($secret, (string) $request->query('token')), 404);

        $tenant = $hosts->resolve((string) $request->query('domain'));

        return response('', $tenant !== null && $tenant->status->allowsDashboard() ? 200 : 404);
    }
}
