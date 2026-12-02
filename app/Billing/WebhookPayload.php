<?php

declare(strict_types=1);

namespace App\Billing;

final readonly class WebhookPayload
{
    /** @param array<string, mixed> $data */
    public function __construct(public string $id, public string $type, public array $data) {}
}
