<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Integration;
use App\Models\Tenant;
use App\Support\Delivery\Aggregators;
use App\Support\Modules\TenantModules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * POST /webhooks/delivery/{integration ulid}. The signature is checked with that integration's secret
 * before anything is read; unknown, disabled or switched-off integrations get 404.
 */
final class DeliveryWebhookController
{
    public function __invoke(Request $request, string $integration, Aggregators $aggregators): JsonResponse
    {
        $record = Integration::withoutTenancy()->where('ulid', $integration)->where('provider', '!=', 'uber_direct')->where('is_enabled', true)->first();
        $tenant = $record === null ? null : Tenant::query()->find($record->tenant_id);

        abort_unless($record !== null && $tenant instanceof Tenant && app(TenantModules::class)->enabled($tenant, 'delivery'), 404);

        return $tenant->run(function () use ($request, $record, $aggregators): JsonResponse {
            $integration = Integration::query()->findOrFail($record->id);
            abort_unless($aggregators->driver($integration)->verify($request, $integration), 401);

            try {
                $order = $aggregators->receive($integration, (array) $request->json()->all());
            } catch (ValidationException $e) {
                $integration->forceFill(['last_error' => mb_substr(implode(' ', $e->validator->errors()->all()), 0, 255)])->save();

                return response()->json(['error' => 'rejected'], 422);
            }

            return response()->json(['order' => $order->reference], 200);
        });
    }
}
