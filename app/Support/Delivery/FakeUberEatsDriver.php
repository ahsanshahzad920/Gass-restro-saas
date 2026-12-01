<?php

declare(strict_types=1);

namespace App\Support\Delivery;

use App\Models\Integration;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * For local work and demos: same payloads and signatures as Uber Eats (secret "fake-secret" unless
 * one is saved), but menu sync and status updates are only written to the log.
 */
final class FakeUberEatsDriver extends UberEatsDriver
{
    public const string SECRET = 'fake-secret';

    public function verify(Request $request, Integration $integration): bool
    {
        $secret = (string) ($integration->config['client_secret'] ?? '') ?: self::SECRET;

        return hash_equals(hash_hmac('sha256', $request->getContent(), $secret), strtolower((string) $request->header('X-Uber-Signature')));
    }

    public function syncMenu(Integration $integration, Collection $items): void
    {
        Log::info('Fake Uber Eats menu sync', ['integration' => $integration->ulid, 'items' => $items->count()]);
    }

    public function pushStatus(Integration $integration, Order $order): void
    {
        Log::info('Fake Uber Eats status', ['order' => $order->external_id, 'status' => $order->status->value]);
    }

    /**
     * A realistic test order for the demo button.
     *
     * @param  list<string>  $itemUlids
     * @return array<string, mixed>
     */
    public static function sample(array $itemUlids): array
    {
        return [
            'id' => 'fake-'.bin2hex(random_bytes(6)),
            'eater' => ['first_name' => 'Uber', 'last_name' => 'Guest'],
            'cart' => ['special_instructions' => 'Leave at the door', 'items' => array_map(fn ($u) => ['external_data' => $u, 'quantity' => 1], $itemUlids)],
        ];
    }
}
