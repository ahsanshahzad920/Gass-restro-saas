<?php

declare(strict_types=1);

namespace App\Support\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * One restaurant's own Stripe account (its keys, its money). REST, no SDK. Card data never reaches
 * our server: the browser's Payment Element sends it straight to Stripe.
 */
final readonly class StripeAccount
{
    private const string API = 'https://api.stripe.com/v1/';

    public const array EVENTS = ['payment_intent.succeeded', 'payment_intent.payment_failed', 'charge.refunded'];

    public function __construct(private string $secret, private string $publishable = '', private bool $testMode = true) {}

    /** The keys must match the chosen mode: sk_test_/pk_test_ in test mode, sk_live_/pk_live_ in live mode. */
    public function modeError(): ?string
    {
        $mode = $this->testMode ? 'test' : 'live';
        $other = $this->testMode ? 'live' : 'test';
        if (! preg_match('/^(sk|rk)_(test|live)_/', $this->secret, $s) || ! preg_match('/^pk_(test|live)_/', $this->publishable, $p)) {
            return __('These do not look like Stripe keys (pk_… and sk_…).');
        }
        if ($s[2] !== $mode || $p[1] !== $mode) {
            return __('You chose :mode mode but entered :other keys.', ['mode' => $mode, 'other' => $other]);
        }

        return null;
    }

    /** A real API call: the account's name when the secret key works. */
    public function test(): string
    {
        $account = $this->call('get', 'account');

        return (string) ($account['settings']['dashboard']['display_name'] ?? $account['business_profile']['name'] ?? $account['id'] ?? 'Stripe');
    }

    /** @return array{id: string, secret: string} */
    public function createWebhook(string $url): array
    {
        $hook = $this->call('post', 'webhook_endpoints', ['url' => $url, 'enabled_events' => self::EVENTS, 'description' => 'Dine In online orders']);

        return ['id' => (string) $hook['id'], 'secret' => (string) $hook['secret']];
    }

    public function deleteWebhook(string $id): void
    {
        $this->call('delete', 'webhook_endpoints/'.$id);
    }

    /**
     * @param  array<string, string>  $metadata
     * @return array{id: string, client_secret: string}
     */
    public function createIntent(int $amountMinor, string $currency, array $metadata, string $idempotencyKey): array
    {
        $intent = $this->call('post', 'payment_intents', [
            'amount' => $amountMinor, 'currency' => strtolower($currency),
            'automatic_payment_methods' => ['enabled' => 'true'], 'metadata' => $metadata,
        ], $idempotencyKey);

        return ['id' => (string) $intent['id'], 'client_secret' => (string) $intent['client_secret']];
    }

    /** @return array<string, mixed> */
    public function intent(string $id): array
    {
        return $this->call('get', 'payment_intents/'.$id);
    }

    public function refund(string $paymentIntent, int $amountMinor): string
    {
        return (string) $this->call('post', 'refunds', ['payment_intent' => $paymentIntent, 'amount' => $amountMinor])['id'];
    }

    /**
     * Verifies the Stripe-Signature header with this restaurant's webhook secret.
     *
     * @return array<string, mixed>
     */
    public static function verify(Request $request, string $secret): array
    {
        $header = (string) $request->header('Stripe-Signature');
        if ($secret === '' || $header === '') {
            throw new PaymentException('missing secret or signature');
        }
        $time = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            $k === 't' ? $time = (int) $v : ($k === 'v1' ? $signatures[] = $v : null);
        }
        $payload = $request->getContent();
        $expected = hash_hmac('sha256', $time.'.'.$payload, $secret);
        if ($time === null || abs(time() - $time) > 300 || ! array_filter($signatures, fn (string $s): bool => hash_equals($expected, $s))) {
            throw new PaymentException('bad signature');
        }

        return (array) json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $data = [], ?string $idempotencyKey = null): array
    {
        try {
            $response = $this->http($idempotencyKey)->{$method}($path, $data);
        } catch (ConnectionException $e) {
            throw new PaymentException(__('Could not reach Stripe. Try again.'), previous: $e);
        }
        if ($response->failed()) {
            throw new PaymentException('Stripe: '.($response->json('error.message') ?? 'HTTP '.$response->status()));
        }

        return (array) $response->json();
    }

    private function http(?string $idempotencyKey): PendingRequest
    {
        $http = Http::baseUrl(self::API)->withToken($this->secret)->asForm()->acceptJson()->timeout(20)->connectTimeout(5);

        return $idempotencyKey !== null ? $http->withHeaders(['Idempotency-Key' => $idempotencyKey]) : $http;
    }
}
