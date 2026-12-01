<?php

declare(strict_types=1);

// Reports use the existing reports.view permission; the Hub has its own.
return [
    'key' => 'reports',
    'label' => 'Reports & Hub',
    'group' => 'Reports',
    'area' => 'reports',
    'requires' => ['orders'],
    'permissions' => ['hub.view'],
    'descriptions' => ['hub.view' => 'See the Hub dashboard'],
    'grants' => ['manager' => '*', 'accountant' => ['hub.view'], 'cashier' => ['hub.view']],
];
