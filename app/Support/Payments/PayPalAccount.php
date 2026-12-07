<?php

declare(strict_types=1);

namespace App\Support\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** One restaurant's own PayPal Business account (REST v2 orders; create and capture on our server). */
final class PayPalAccount
{
    public const array EVENTS = ['PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.REFUNDED'];

    private ?string $token = null;

    public function __construct(private readonly string $clientId, private readonly string $secret, private readonly bool $sandbox = true) {}

    public function base(): string
    {
        return $this->sandbox ? 'https://api-m.sandbox.paypal.com/' : 'https://api-m.paypal.com/';
    }

    /** A real API call: an access token from the chosen environment (sandbox keys fail on live and vice versa). */
    public function test(): string
    {
        $this->token();

        return $this->sandbox ? 'PayPal (sandbox)' : 'PayPal (live)';
    }

    public function createWebhook(string $url): string
    {
        return (string) $this->call('post', 'v1/notifications/webhooks', ['url' => $url, 'event_types' => array_map(fn (string $e): array => ['name' => $e], self::EVENTS)])['id'];
    }

    public function deleteWebhook(string $id): void
    {
        $this->call('delete', 'v1/notifications/webhooks/'.$id);
    }

    public function createOrder(int $amountMinor, string $currency, int $decimals, string $reference): string
    {
        return (string) $this->call('post', 'v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [['reference_id' => $reference, 'custom_id' => $reference, 'amount' => ['currency_code' => strtoupper($currency), 'value' => self::decimal($amountMinor, $decimals)]]],
        ], 'create-'.$reference)['id'];
    }

    /**
     * Captures an approved order.
     *
     * @return array{status: string, capture_id: string|null, amount: string|null, reference: string|null}
     */
    public function capture(string $orderId): array
    {
        $result = $this->call('post', 'v2/checkout/orders/'.$orderId.'/capture', [], 'capture-'.$orderId);
        $unit = $result['purchase_units'][0] ?? [];
        $capture = $unit['payments']['captures'][0] ?? [];

        return ['status' => (string) ($capture['status'] ?? $result['status'] ?? ''), 'capture_id' => $capture['id'] ?? null, 'amount' => $capture['amount']['value'] ?? null, 'reference' => $unit['reference_id'] ?? $capture['custom_id'] ?? null];
    }

    public function refund(string $captureId, int $amountMinor, string $currency, int $decimals): string
    {
        return (string) $this->call('post', 'v2/payments/captures/'.$captureId.'/refund', ['amount' => ['currency_code' => strtoupper($currency), 'value' => self::decimal($amountMinor, $decimals)]], 'refund-'.$captureId.'-'.$amountMinor.'-'.now()->timestamp)['id'];
    }

    /**
     * Asks PayPal to verify the webhook signature for this restaurant's webhook id.
     *
     * @return array<string, mixed>
     */
    public function verify(Request $request, string $webhookId): array
    {
        $event = (array) json_decode($request->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $check = $this->call('post', 'v1/notifications/verify-webhook-signature', [
            'auth_algo' => $request->header('paypal-auth-algo'), 'cert_url' => $request->header('paypal-cert-url'),
            'transmission_id' => $request->header('paypal-transmission-id'), 'transmission_sig' => $request->header('paypal-transmission-sig'),
            'transmission_time' => $request->header('paypal-transmission-time'), 'webhook_id' => $webhookId, 'webhook_event' => $event,
        ]);
        if (($check['verification_status'] ?? '') !== 'SUCCESS') {
            throw new PaymentException('verification failed');
        }

        return $event;
    }

    public static function decimal(int $minor, int $decimals): string
    {
        return number_format($minor / (10 ** $decimals), $decimals, '.', '');
    }

    private function token(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }
        try {
            $response = Http::baseUrl($this->base())->withBasicAuth($this->clientId, $this->secret)->asForm()->acceptJson()->timeout(20)
                ->post('v1/oauth2/token', ['grant_type' => 'client_credentials']);
        } catch (ConnectionException $e) {
            throw new PaymentException(__('Could not reach PayPal. Try again.'), previous: $e);
        }
        if ($response->failed()) {
            throw new PaymentException('PayPal: '.($response->json('error_description') ?? 'HTTP '.$response->status()));
        }

        return $this->token = (string) $response->json('access_token');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $data = [], ?string $requestId = null): array
    {
        try {
            $response = $this->http($requestId)->{$method}($path, $data === [] && $method === 'post' ? (object) [] : $data);
        } catch (ConnectionException $e) {
            throw new PaymentException(__('Could not reach PayPal. Try again.'), previous: $e);
        }
        if ($response->failed()) {
            throw new PaymentException('PayPal: '.($response->json('message') ?? $response->json('details.0.description') ?? 'HTTP '.$response->status()));
        }

        return (array) $response->json();
    }

    private function http(?string $requestId): PendingRequest
    {
        $http = Http::baseUrl($this->base())->withToken($this->token())->asJson()->acceptJson()->timeout(20)->connectTimeout(5);

        return $requestId !== null ? $http->withHeaders(['PayPal-Request-Id' => $requestId]) : $http;
    }
}
