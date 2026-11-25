<?php

declare(strict_types=1);

/*
 * Token presets. A template is one of these plus its own Blade layouts in resources/views/templates.
 * The six real templates arrive in phase 7. "slate" exists to prove that a preset can change
 * everything without touching a component.
 */
return [
    'default' => [
        'display' => 'bricolage',
        'body' => 'figtree',
        'corners' => 'soft',
        'card' => 'plate',
        'shadow' => 'soft',
        'primary' => '#1a5a3e',
        'accent' => '#f3a51c',
        'surfaces' => [
            'paper' => '#f5f8f3', 'card' => '#ffffff', 'sunken' => '#eaf0e8', 'line' => '#dbe4da',
            'line-strong' => '#75867a', 'ink' => '#13251c', 'ink-soft' => '#48594f',
        ],
    ],

    'slate' => [
        'display' => 'young-serif',
        'body' => 'figtree',
        'corners' => 'square',
        'card' => 'photo',
        'shadow' => 'flat',
        'primary' => '#2b3a67',
        'accent' => '#d9b44a',
        'surfaces' => [
            'paper' => '#f3f4f8', 'card' => '#ffffff', 'sunken' => '#e7e9f1', 'line' => '#d3d7e3',
            'line-strong' => '#747b92', 'ink' => '#171b2c', 'ink-soft' => '#4c536b',
        ],
    ],
];
