<?php

declare(strict_types=1);

namespace App\Support\Assistant\Llm;

/**
 * A chat model behind the assistant. Messages, tools and returned content use the Anthropic Messages
 * wire format (snake_case arrays), which the conversation store keeps unchanged between turns.
 */
interface LlmProvider
{
    /**
     * @param  list<array<string, mixed>>  $system  text blocks
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     *
     * @throws LlmException when the provider cannot answer (timeout, outage, bad credentials)
     */
    public function complete(array $system, array $messages, array $tools): LlmResponse;
}
