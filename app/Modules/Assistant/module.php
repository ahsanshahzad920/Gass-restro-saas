<?php

declare(strict_types=1);

// Off unless the restaurant's plan includes "module.assistant" (Platform > Plans) and the owner keeps it on.
return [
    'key' => 'assistant',
    'label' => 'AI assistant',
    'group' => 'Website',
    'requires' => ['website', 'orders'],
    'permissions' => [
        'assistant.conversations',
        'assistant.settings',
    ],
    'descriptions' => [
        'assistant.conversations' => 'Read AI assistant conversations',
        'assistant.settings' => 'Change the AI assistant settings',
    ],
    'notifications' => [
        'assistant.handoff' => 'A guest asks the AI assistant for a member of staff',
    ],
    'grants' => [
        'manager' => '*',
    ],
];
