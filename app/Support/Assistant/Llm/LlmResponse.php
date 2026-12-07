<?php

declare(strict_types=1);

namespace App\Support\Assistant\Llm;

final readonly class LlmResponse
{
    /** @param list<array<string, mixed>> $content wire-format blocks, kept as returned (thinking included) */
    public function __construct(
        public array $content,
        public string $stopReason,
        public int $tokensIn = 0,
        public int $tokensOut = 0,
    ) {}

    /** @return list<array<string, mixed>> */
    public function toolCalls(): array
    {
        return array_values(array_filter($this->content, fn (array $b): bool => ($b['type'] ?? null) === 'tool_use'));
    }

    public function text(): string
    {
        return trim(implode("\n", array_map(
            fn (array $b): string => (string) ($b['text'] ?? ''),
            array_filter($this->content, fn (array $b): bool => ($b['type'] ?? null) === 'text'),
        )));
    }
}
