<?php

declare(strict_types=1);

return [
    'sets' => [
        // Our local Lucide files, so Filament and Blade draw from the same icons.
        'lucide' => [
            'path' => 'resources/svg/lucide',
            'prefix' => 'lucide',
            'fallback' => '',
            'class' => '',
            'attributes' => [],
        ],
    ],
    'class' => '',
    'attributes' => [],
    'fallback' => '',
    'components' => [
        'disabled' => true,
        'default' => 'blade-icon',
    ],
];
