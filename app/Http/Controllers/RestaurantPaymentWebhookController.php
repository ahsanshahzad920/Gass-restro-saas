<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Orders\TakePayment;
use App\Enums\PaymentGateway as Key;
use App\Enums\WebhookStatus;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\Tenant;
use App\Models\WebhookEvent;
use App\Support\Payments\PaymentException;
use App\Support\Payments\RestaurantPayments;
use App\Support\Payments\StripeAccount;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * /webhooks/stripe/{restaurant-ulid} and /webhooks/paypal/{restaurant-ulid}: events from the
 * restaurant's OWN account, verified with that restaurant's webhook secret / id, stored once in
 * webhook_events (scope tenant:{id}) and applied: paid, failed, refunded.
 */
final class RestaurantPaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway, string $ulid): JsonResponse
    {
        $key = Key::from($gateway);
        $tenant = Tenant::query()->where('ulid', $ulid)->firstOrFail();

        return $tenant->run(function () use ($request, $key, $tenant): JsonResponse {
            $payments = app(RestaurantPayments::class);
            $credentials = (array) $payments->row($key)->credentials;
            try {
                $event = $key === Key::Stripe
                    ? StripeAccount::verify($request, (string) ($credentials['webhook_secret'] ?? ''))
                    : $payments->paypal()->verify($request, (string) ($credentials['webhook_id'] ?? ''));
            } catch (PaymentException|\JsonException $e) {
                report($e);

                return response()->json(['error' => 'invalid'], 400);
            }

            try {
                $row = (new WebhookEvent)->forceFill([
                    'tenant_id' => $tenant->id, 'scope' => 'tenant:'.$tenant->id, 'gateway' => $key,
                    'event_id' => (string) ($event['id'] ?? ''), 'event_type' => (string) ($event['type'] ?? $event['event_type'] ?? ''),
                    'payload' => $event, 'status' => WebhookStatus::Received,
                ]);
                $row->save();
            } catch (UniqueConstraintViolationException) {
                return response()->json(['ok' => true, 'duplicate' => true]);
            }

            $started = hrtime(true);
            try {
                $applied = $key === Key::Stripe ? $this->stripe($event) : $this->paypal($event);
                $row->forceFill(['status' => $applied ? WebhookStatus::Processed : WebhookStatus::Ignored, 'processed_at' => now(), 'attempts' => 1, 'processing_ms' => intdiv(hrtime(true) - $started, 1_000_000)])->save();
            } catch (Throwable $e) {
                report($e);
                $row->forceFill(['status' => WebhookStatus::Failed, 'error' => mb_substr($e->getMessage(), 0, 500), 'attempts' => 1])->save();

                return response()->json(['error' => 'failed'], 500);
            }

            return response()->json(['ok' => true]);
        });
    }

    /** @param array<string, mixed> $event */
    private function stripe(array $event): bool
    {
        $object = (array) ($event['data']['object'] ?? []);
        $payments = app(RestaurantPayments::class);

        switch ($event['type'] ?? '') {
            case 'payment_intent.succeeded':
                $order = Order::query()->where('payment_reference', (string) ($object['id'] ?? ''))->first();
                if ($order === null) {
                    return false;
                }
                $payments->markPaid($order, Key::Stripe, (string) $object['id'], (int) ($object['amount_received'] ?? $object['amount'] ?? 0));

                return true;

            case 'payment_intent.payment_failed':
                return Order::query()->where('payment_reference', (string) ($object['id'] ?? ''))->exists();

            case 'charge.refunded':
                // Refunds made in the Stripe dashboard: record what we have not recorded yet.
                $payment = OrderPayment::query()->where('gateway_reference', (string) ($object['payment_intent'] ?? ''))->first();
                if ($payment === null) {
                    return false;
                }
                $recorded = (int) OrderRefund::query()->where('order_payment_id', $payment->id)->sum('amount_minor');
                $missing = (int) ($object['amount_refunded'] ?? 0) - $recorded;
                if ($missing > 0) {
                    app(TakePayment::class)->refund($payment, min($missing, $payment->amount_minor - $recorded), __('Refunded in Stripe'), gatewayReference: (string) ($object['id'] ?? ''));
                }

                return $missing > 0;
        }

        return false;
    }

    /** @param array<string, mixed> $event */
    private function paypal(array $event): bool
    {
        $resource = (array) ($event['resource'] ?? []);

        switch ($event['event_type'] ?? '') {
            case 'PAYMENT.CAPTURE.COMPLETED':
                $order = Order::query()->where('reference', (string) ($resource['custom_id'] ?? ''))->first();
                if ($order === null) {
                    return false;
                }
                $decimals = app(RestaurantPayments::class)->decimals($order->currency_code);
                app(RestaurantPayments::class)->markPaid($order, Key::PayPal, (string) $resource['id'], (int) round((float) ($resource['amount']['value'] ?? 0) * 10 ** $decimals));

                return true;

            case 'PAYMENT.CAPTURE.DENIED':
                return Order::query()->where('reference', (string) ($resource['custom_id'] ?? ''))->exists();

            case 'PAYMENT.CAPTURE.REFUNDED':
                // resource is the refund; its "up" link points to the capture.
                $captureId = collect((array) ($resource['links'] ?? []))->firstWhere('rel', 'up')['href'] ?? '';
                $payment = OrderPayment::query()->where('gateway_reference', basename((string) $captureId))->first();
                if ($payment === null || OrderRefund::query()->where('gateway_reference', (string) ($resource['id'] ?? ''))->exists()) {
                    return false;
                }
                $decimals = app(RestaurantPayments::class)->decimals($payment->currency_code);
                $recorded = (int) OrderRefund::query()->where('order_payment_id', $payment->id)->sum('amount_minor');
                $amount = min((int) round((float) ($resource['amount']['value'] ?? 0) * 10 ** $decimals), $payment->amount_minor - $recorded);
                if ($amount > 0) {
                    app(TakePayment::class)->refund($payment, $amount, __('Refunded in PayPal'), gatewayReference: (string) $resource['id']);
                }

                return $amount > 0;
        }

        return false;
    }
}
