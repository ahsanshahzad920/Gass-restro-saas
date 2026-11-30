<?php

declare(strict_types=1);

return [
    'key' => 'alpha',
    'label' => 'Alpha',
    'requires' => ['core'],
    'permissions' => ['widgets' => 'crud', 'widgets.polish'],
    'grants' => ['manager' => '*', 'cashier' => ['widgets.viewAny']],
    'nav' => [['label' => 'Widgets', 'route' => 'test.alpha', 'permission' => 'widgets.viewAny']],
    'settings' => [
        'alpha.delay' => ['type' => 'int', 'default' => 15, 'min' => 1, 'max' => 240, 'scope' => 'branch'],
    ],
];
