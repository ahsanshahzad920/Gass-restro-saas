<?php

declare(strict_types=1);

// AI ordering assistant on restaurant websites. The API key is shared with the concierge (services.anthropic).
return [
    // anthropic | fake. Without an API key the fake provider answers, so nothing calls the network.
    'provider' => env('ASSISTANT_PROVIDER', env('ANTHROPIC_API_KEY') ? 'anthropic' : 'fake'),
    'model' => env('ASSISTANT_MODEL', env('ANTHROPIC_MODEL', 'claude-haiku-5-5')),
    // Each restaurant brings its own Anthropic key (Settings -> AI assistant). The platform key is a
    // fallback only when this is explicitly on; otherwise a restaurant with no key gets rules/fake.
    'allow_platform_key' => env('ASSISTANT_ALLOW_PLATFORM_KEY', false),

    'effort' => env('ASSISTANT_EFFORT', 'low'),
    'max_tokens' => (int) env('ASSISTANT_MAX_TOKENS', 2048),
    'timeout' => (float) env('ASSISTANT_TIMEOUT', 20),

    // Tool rounds per customer message before the assistant gives up and apologises.
    'max_tool_rounds' => 6,
    // Messages sent to the model each turn (older ones are summarised in a later phase).
    'history' => 20,
    'max_message_length' => 500,
    'draft_minutes' => 120,
    'retention_days' => (int) env('ASSISTANT_RETENTION_DAYS', 90),
];
