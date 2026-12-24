<?php

declare(strict_types=1);

return [
    'key' => 'floors',
    'label' => 'Floor & Tables',
    'group' => 'Operations',
    'requires' => ['core'],
    'permissions' => [
        'floors' => 'crud',
        'tables' => 'crud',
        'tables.merge',
        'tables.block',
        'tables.qr',
    ],
    'labels' => ['floors' => 'floors and zones', 'tables' => 'tables'],
    'descriptions' => [
        'tables.merge' => 'Merge and split tables',
        'tables.block' => 'Block tables for a time',
        'tables.qr' => 'Show, print and renew table QR codes',
    ],
    'grants' => [
        'manager' => '*',
        'waiter' => ['tables.viewAny', 'tables.view', 'tables.merge', 'floors.viewAny'],
        // Cashier reads tables (for dine-in) but not the Floors/zones editor.
        'cashier' => ['tables.viewAny', 'tables.view'],
    ],
];
