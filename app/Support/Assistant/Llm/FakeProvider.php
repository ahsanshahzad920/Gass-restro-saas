<?php

declare(strict_types=1);

namespace App\Support\Assistant\Llm;

/**
 * Offline stand-in for tests and for local work without an API key. Tests queue responses with
 * push(); with nothing queued it replies with a short canned message. Every request is recorded.
 */
final class FakeProvider implements LlmProvider
{
    /** @var list<LlmResponse|LlmException> */
    private array $queue = [];

    /** @var list<array{system: list<array<string, mixed>>, messages: list<array<string, mixed>>, tools: list<array<string, mixed>>}> */
    public array $requests = [];

    public function push(LlmResponse|LlmException ...$responses): self
    {
        array_push($this->queue, ...$responses);

        return $this;
    }

    public static function text(string $text): LlmResponse
    {
        return new LlmResponse([['type' => 'text', 'text' => $text]], 'end_turn', 10, 5);
    }

    /** @param array<string, mixed> $input */
    public static function toolCall(string $name, array $input = [], string $id = 'toolu_fake'): LlmResponse
    {
        return new LlmResponse([['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input]], 'tool_use', 10, 5);
    }

    public function complete(array $system, array $messages, array $tools): LlmResponse
    {
        $this->requests[] = ['system' => $system, 'messages' => $messages, 'tools' => $tools];
        $next = array_shift($this->queue) ?? self::text(__('I am the test assistant. Ask me about the menu.'));

        if ($next instanceof LlmException) {
            throw $next;
        }

        return $next;
    }
}
