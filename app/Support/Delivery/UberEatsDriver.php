<?php

declare(strict_types=1);

namespace App\Support\Delivery;

use App\Enums\OrderStatus;
use App\Models\Integration;
use App\Models\MenuItem;
use App\Models\Order;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Uber Eats over HTTPS. Needs partner credentials (client id, client secret, store id) saved on the
 * integration screen. Webhooks are signed with HMAC-SHA256 of the raw body using the client secret.
 */
class UberEatsDriver implements AggregatorDriver
{
    public const string API = 'https://api.uber.com';

    public function verify(Request $request, Integration $integration): bool
    {
        $secret = (string) ($integration->config['client_secret'] ?? '');
        $signature = (string) $request->header('X-Uber-Signature');

        return $secret !== '' && $signature !== '' && hash_equals(hash_hmac('sha256', $request->getContent(), $secret), strtolower($signature));
    }

    public function parseOrder(array $payload): array
    {
        $cart = (array) ($payload['cart'] ?? []);

        return [
            'external_id' => (string) ($payload['id'] ?? throw new RuntimeException('Order id missing')),
            'customer_name' => trim((string) (($payload['eater']['first_name'] ?? '').' '.($payload['eater']['last_name'] ?? ''))) ?: 'Uber Eats guest',
            'notes' => isset($cart['special_instructions']) ? (string) $cart['special_instructions'] : null,
            'items' => array_map(fn (array $item): array => [
                'menu_item_ulid' => (string) ($item['external_data'] ?? $item['id'] ?? ''),
                'quantity' => (int) ($item['quantity'] ?? 1),
                'notes' => isset($item['special_instructions']) ? (string) $item['special_instructions'] : null,
            ], array_values((array) ($cart['items'] ?? []))),
        ];
    }

    public function syncMenu(Integration $integration, Collection $items): void
    {
        $this->client($integration)->put(self::API.'/v2/eats/stores/'.$integration->config['store_id'].'/menus', [
            'items' => $items->map(fn (MenuItem $item): array => [
                'id' => $item->ulid, 'external_data' => $item->ulid, 'title' => ['translations' => ['en' => $item->getTranslation('name', 'en')]],
                'price_info' => ['price' => $item->price_minor], 'suspension_info' => $item->sold_out_until?->isFuture() ? ['suspension' => ['suspend_until' => $item->sold_out_until->timestamp]] : null,
            ])->values()->all(),
        ])->throw();
    }

    public function pushStatus(Integration $integration, Order $order): void
    {
        $action = match ($order->status) {
            OrderStatus::Accepted => 'accept_pos_order',
            OrderStatus::Cancelled => 'deny_pos_order',
            OrderStatus::Ready => 'ready_for_pickup',
            default => null,
        };

        if ($action !== null) {
            $this->client($integration)->post(self::API.'/v1/eats/orders/'.$order->external_id.'/'.$action, ['reason' => $order->cancel_reason])->throw();
        }
    }

    private function client(Integration $integration): PendingRequest
    {
        $token = Http::asForm()->post('https://login.uber.com/oauth/v2/token', [
            'client_id' => $integration->config['client_id'] ?? '', 'client_secret' => $integration->config['client_secret'] ?? '',
            'grant_type' => 'client_credentials', 'scope' => 'eats.store eats.order',
        ])->throw()->json('access_token');

        return Http::withToken((string) $token)->acceptJson()->timeout(15);
    }
}
