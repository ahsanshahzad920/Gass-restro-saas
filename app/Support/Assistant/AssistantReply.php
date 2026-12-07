<?php

declare(strict_types=1);

namespace App\Support\Assistant;

final readonly class AssistantReply
{
    public function __construct(public string $conversation, public string $text, public bool $failed = false) {}

    /** @return array{conversation: string, reply: string, failed: bool} */
    public function toArray(): array
    {
        return ['conversation' => $this->conversation, 'reply' => $this->text, 'failed' => $this->failed];
    }
}
