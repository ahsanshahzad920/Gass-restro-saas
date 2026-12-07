<?php

declare(strict_types=1);

namespace App\Support\Delivery;

use App\Support\Payments\PaymentException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Uber Direct (Uber's couriers for our own website orders), with the restaurant's own Direct account.
 * OAuth client credentials (scope eats.deliveries); quotes, deliveries, cancel; signed webhooks.
 * Test mode = the account's test customer id; in test mode a robo courier runs the delivery.
 */
final class UberDirectClient
{
    private const string AUTH = 'https://auth.uber.com/oauth/v2/token';

    private const string API = 'https://api.uber.com/v1/customers/';

    public function __construct(private readonly string $customerId, private readonly string $clientId, private readonly string $secret, private readonly bool $testMode = true) {}

    /** A real call: a token for this client (wrong id or secret fails). */
    public function test(): void
    {
        Cache::forget($this->cacheKey());
        $this->token();
    }

    /**
     * @param  array<string, string>  $pickup  street, city, state, postcode, country
     * @param  array<string, string>  $dropoff
     * @return array{id: string, fee: int, currency: string, eta: string|null, minutes: int|null, expires: string|null}
     */
    public function quote(array $pickup, array $dropoff, ?float $pickupLat = null, ?float $pickupLng = null): array
    {
        $q = $this->call('post', 'delivery_quotes', array_filter([
            'pickup_address' => self::address($pickup), 'dropoff_address' => self::address($dropoff),
            'pickup_latitude' => $pickupLat, 'pickup_longitude' => $pickupLng,
        ], fn ($v) => $v !== null));

        return ['id' => (string) $q['id'], 'fee' => (int) ($q['fee'] ?? 0), 'currency' => strtoupper((string) ($q['currency'] ?? $q['currency_type'] ?? '')),
            'eta' => $q['dropoff_eta'] ?? null, 'minutes' => isset($q['duration']) ? (int) $q['duration'] : null, 'expires' => $q['expires'] ?? null];
    }

    /**
     * @param  array<string, mixed>  $data  quote_id, pickup/dropoff name, address, phone, manifest_items, external_id
     * @return array{id: string, status: string, tracking_url: string|null, courier: string|null}
     */
    public function create(array $data): array
    {
        if ($this->testMode) {
            $data['test_specifications'] = ['robo_courier_specification' => ['mode' => 'auto']];
        }
        $d = $this->call('post', 'deliveries', $data);

        return ['id' => (string) $d['id'], 'status' => (string) ($d['status'] ?? 'pending'), 'tracking_url' => $d['tracking_url'] ?? null, 'courier' => $d['courier']['name'] ?? null];
    }

    public function cancel(string $deliveryId): void
    {
        $this->call('post', 'deliveries/'.$deliveryId.'/cancel');
    }

    /** Uber signs the raw body with the webhook signing key (HMAC-SHA256, hex). */
    public static function verify(Request $request, string $signingKey): bool
    {
        $signature = (string) ($request->header('x-uber-signature') ?? $request->header('x-postmates-signature') ?? '');

        return $signingKey !== '' && $signature !== '' && hash_equals(hash_hmac('sha256', $request->getContent(), $signingKey), $signature);
    }

    /** @param array<string, string> $a */
    public static function address(array $a): string
    {
        return (string) json_encode(['street_address' => array_values(array_filter([$a['street'] ?? '', $a['street2'] ?? ''])), 'city' => $a['city'] ?? '',
            'state' => $a['state'] ?? '', 'zip_code' => $a['postcode'] ?? '', 'country' => strtoupper($a['country'] ?? 'AU')]);
    }

    private function cacheKey(): string
    {
        return 'uber-direct-token:'.hash('sha256', $this->clientId.$this->secret);
    }

    private function token(): string
    {
        return Cache::remember($this->cacheKey(), now()->addMinutes(50), function (): string {
            try {
                $response = Http::asForm()->acceptJson()->timeout(20)->post(self::AUTH, [
                    'client_id' => $this->clientId, 'client_secret' => $this->secret, 'grant_type' => 'client_credentials', 'scope' => 'eats.deliveries',
                ]);
            } catch (ConnectionException $e) {
                throw new PaymentException(__('Could not reach Uber. Try again.'), previous: $e);
            }
            if ($response->failed() || ! $response->json('access_token')) {
                throw new PaymentException('Uber: '.($response->json('error_description') ?? $response->json('error') ?? 'HTTP '.$response->status()));
            }

            return (string) $response->json('access_token');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $data = []): array
    {
        try {
            $response = $this->http()->{$method}(self::API.$this->customerId.'/'.$path, $data);
        } catch (ConnectionException $e) {
            throw new PaymentException(__('Could not reach Uber. Try again.'), previous: $e);
        }
        if ($response->failed()) {
            throw new PaymentException((string) ($response->json('message') ?? $response->json('code') ?? 'Uber: HTTP '.$response->status()));
        }

        return (array) $response->json();
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->token())->asJson()->acceptJson()->timeout(20)->connectTimeout(5);
    }
}
