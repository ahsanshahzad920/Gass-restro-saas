<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Billing\BillingException;
use App\Billing\Gateways;
use App\Enums\PaymentGateway as GatewayKey;
use App\Enums\WebhookStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessBillingWebhook;
use App\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stripe and PayPal post subscription events here. Each event is verified, stored once
 * (webhook_events is unique per gateway and event id) and processed on the queue.
 */
final class WebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway, Gateways $gateways): JsonResponse
    {
        $key = GatewayKey::tryFrom($gateway);
        if ($key === null || ! in_array($key, Gateways::SUPPORTED, true)) {
            abort(404);
        }

        try {
            $payload = $gateways->get($key)->parseWebhook($request);
        } catch (BillingException|\JsonException $e) {
            report($e);

            return response()->json(['error' => 'invalid'], 400);
        }

        try {
            $event = (new WebhookEvent)->forceFill([
                'scope' => 'platform',
                'gateway' => $key,
                'event_id' => $payload->id,
                'event_type' => $payload->type,
                'payload' => $payload->data,
                'status' => WebhookStatus::Received,
            ]);
            $event->save();
        } catch (UniqueConstraintViolationException) {
            return response()->json(['ok' => true, 'duplicate' => true]);
        }

        ProcessBillingWebhook::dispatch($event->id);

        return response()->json(['ok' => true]);
    }
}
