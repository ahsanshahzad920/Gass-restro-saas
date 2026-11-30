<?php

declare(strict_types=1);

// Always on. Shared lookups and settings that every other module relies on.
return [
    'key' => 'core',
    'label' => 'Core',
    'area' => 'settings',
    'core' => true,
    'permissions' => [
        'reasons' => 'crud',
        'staff.pin.unlock',
    ],
    'grants' => [
        'manager' => '*',
    ],
    'settings' => [
        'taxes.inclusive' => ['type' => 'bool', 'default' => false],
        'taxes.rounding' => ['type' => 'enum', 'options' => ['line', 'order'], 'default' => 'line'],
        'orders.reference_prefix' => ['type' => 'string', 'default' => 'ORD', 'max' => 6],
        'receipt.footer' => ['type' => 'string', 'default' => '', 'scope' => 'branch', 'max' => 500],
    ],
];
