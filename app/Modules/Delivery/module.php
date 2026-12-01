<?php

declare(strict_types=1);

return [
    'key' => 'delivery',
    'label' => 'Delivery apps',
    'group' => 'Settings',
    'area' => 'settings',
    'requires' => ['orders'],
    'permissions' => ['integrations.manage'],
    'descriptions' => ['integrations.manage' => 'Connect delivery apps and sync the menu to them'],
    'grants' => ['manager' => '*'],
];
