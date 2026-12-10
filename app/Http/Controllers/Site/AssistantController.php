<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Models\Customer;
use App\Models\Tenant;
use App\Support\Ai\TenantAi;
use App\Support\Assistant\AssistantGateway;
use App\Support\Assistant\ConversationStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The AI ordering assistant on a restaurant's own host. Behind the tenant middleware (host decides the
 * restaurant) and the "assistant" module. Website pages are cached HTML without a CSRF token, so the
 * widget first calls show(), which is never cached and returns one; every POST is CSRF-checked.
 */
final class AssistantController
{
    public function __construct(private readonly ConversationStore $store) {}

    public function show(Request $request): JsonResponse
    {
        $conversation = $this->store->current($request->session(), $this->customer());

        return response()->json([
            'csrf_token' => csrf_token(),
            'conversation' => $conversation?->ulid,
            'messages' => $conversation !== null ? $this->store->transcript($conversation) : [],
        ])->header('Cache-Control', 'no-store');
    }

    public function message(Request $request, AssistantGateway $gateway): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:'.(int) config('assistant.max_message_length')]]);
        $tenant = tenant();
        abort_unless($tenant instanceof Tenant, 404);

        if ($gateway->limitReached($tenant)) {
            return response()->json(['reply' => __('The assistant is not available right now. You can still order from the menu.'), 'failed' => true, 'limit' => true], 429);
        }

        $customer = $this->customer();
        $conversation = $this->store->currentOrStart($request->session(), $customer);

        $reply = $gateway->reply($tenant, $conversation, $customer, trim($data['message']))->toArray();
        // So we can verify which engine answered (anthropic with the tenant's key, or the fake fallback).
        $reply['source'] ??= app(TenantAi::class)->source();

        return response()->json($reply)->header('Cache-Control', 'no-store');
    }

    private function customer(): ?Customer
    {
        $customer = auth('customer')->user();

        return $customer instanceof Customer ? $customer : null;
    }
}
