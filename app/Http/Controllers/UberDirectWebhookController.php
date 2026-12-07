<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Integration;
use App\Models\Tenant;
use App\Support\Delivery\UberDirect;
use App\Support\Delivery\UberDirectClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /webhooks/uber-direct/{integration-ulid}: courier status from the restaurant's Uber Direct account,
 * signed with its webhook signing key. Applying the same status twice changes nothing.
 */
final class UberDirectWebhookController extends Controller
{
    public function __invoke(Request $request, string $ulid): JsonResponse
    {
        $tenantId = Integration::withoutTenancy()->where('ulid', $ulid)->where('provider', UberDirect::PROVIDER)->value('tenant_id');
        $tenant = $tenantId !== null ? Tenant::query()->find($tenantId) : null;
        abort_if($tenant === null, 404);

        return $tenant->run(function () use ($request, $ulid): JsonResponse {
            $integration = Integration::query()->where('ulid', $ulid)->firstOrFail();
            if (! UberDirectClient::verify($request, (string) ($integration->config['signing_key'] ?? ''))) {
                return response()->json(['error' => 'invalid'], 400);
            }
            $applied = app(UberDirect::class)->apply((array) $request->json()->all());

            return response()->json(['ok' => true, 'applied' => $applied]);
        });
    }
}
