<?php

declare(strict_types=1);

namespace App\Support\Assistant;

use App\Enums\ConversationStatus;
use App\Models\AiConversation;
use App\Models\AiEvent;
use App\Models\AiMessage;
use App\Models\Customer;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

/**
 * Finds and stores conversations. A conversation belongs to one restaurant (tenant scope) and to one
 * browser session (a random token kept in the session, stored hashed). A conversation started by a
 * signed-in customer is only ever reopened by that customer.
 */
final class ConversationStore
{
    private const string TOKEN = 'assistant.token';

    public function current(Session $session, ?Customer $customer): ?AiConversation
    {
        $token = $session->get(self::TOKEN);
        if (! is_string($token)) {
            return null;
        }

        $conversation = AiConversation::query()
            ->where('session_hash', hash('sha256', $token))
            ->where('status', ConversationStatus::Active)
            ->where('last_activity_at', '>=', now()->subDay())
            ->latest('id')
            ->first();

        if ($conversation === null || ($conversation->customer_id !== null && $conversation->customer_id !== $customer?->id)) {
            return null;
        }

        return $conversation;
    }

    public function currentOrStart(Session $session, ?Customer $customer): AiConversation
    {
        $conversation = $this->current($session, $customer);
        if ($conversation !== null) {
            if ($conversation->customer_id === null && $customer !== null) {
                $conversation->forceFill(['customer_id' => $customer->id])->save();
            }

            return $conversation;
        }

        $token = $session->get(self::TOKEN);
        if (! is_string($token)) {
            $token = Str::random(48);
            $session->put(self::TOKEN, $token);
        }

        $conversation = new AiConversation;
        $conversation->forceFill([
            'customer_id' => $customer?->id,
            'session_hash' => hash('sha256', $token),
            'status' => ConversationStatus::Active,
            'locale' => app()->getLocale(),
            'last_activity_at' => now(),
        ])->save();

        return $conversation;
    }

    /**
     * The last messages to send to the model. Starts at a guest's own text message, so a tool result
     * is never separated from the tool call it answers.
     *
     * @return list<array{role: string, content: list<array<string, mixed>>}>
     */
    public function history(AiConversation $conversation): array
    {
        $rows = AiMessage::query()->where('ai_conversation_id', $conversation->id)
            ->latest('id')->limit((int) config('assistant.history'))->get()->reverse()->values();

        while ($rows->isNotEmpty() && ! $this->isGuestText($rows->first())) {
            $rows->shift();
        }

        return $rows->map(fn (AiMessage $m): array => ['role' => $m->role, 'content' => $m->content])->values()->all();
    }

    /** @param list<array<string, mixed>> $content */
    public function append(AiConversation $conversation, string $role, array $content, int $in = 0, int $out = 0): AiMessage
    {
        $message = new AiMessage;
        $message->forceFill(['ai_conversation_id' => $conversation->id, 'role' => $role, 'content' => $content, 'tokens_in' => $in, 'tokens_out' => $out])->save();

        return $message;
    }

    /** @param array<string, mixed> $meta */
    public function event(AiConversation $conversation, string $type, array $meta = []): void
    {
        (new AiEvent)->forceFill(['ai_conversation_id' => $conversation->id, 'type' => $type, 'meta' => $meta === [] ? null : $meta])->save();
    }

    /**
     * What the widget shows: guest and assistant text only (no tool traffic).
     *
     * @return list<array{role: string, text: string}>
     */
    public function transcript(AiConversation $conversation): array
    {
        return AiMessage::query()->where('ai_conversation_id', $conversation->id)->orderBy('id')->get()
            ->map(fn (AiMessage $m): array => ['role' => $m->role, 'text' => trim(implode("\n", array_map(
                fn (array $b): string => (string) $b['text'],
                array_filter($m->content, fn (array $b): bool => ($b['type'] ?? null) === 'text'),
            )))])
            ->filter(fn (array $m): bool => $m['text'] !== '')->values()->all();
    }

    private function isGuestText(AiMessage $message): bool
    {
        return $message->role === 'user' && collect($message->content)->contains(fn (array $b): bool => ($b['type'] ?? null) === 'text');
    }
}
