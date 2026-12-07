<?php

declare(strict_types=1);

namespace App\Support\Assistant\Tools;

use App\Models\AiConversation;
use App\Models\Customer;
use App\Models\Tenant;

/** Who and where a tool runs for. Built by the server from the request, never from model output. */
final readonly class ToolContext
{
    public function __construct(
        public Tenant $tenant,
        public AiConversation $conversation,
        public ?Customer $customer,
    ) {}
}
