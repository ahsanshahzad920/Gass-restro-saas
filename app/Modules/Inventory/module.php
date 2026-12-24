<?php

declare(strict_types=1);

return [
    'key' => 'inventory',
    'label' => 'Inventory',
    'group' => 'Inventory',
    'requires' => ['orders'],
    'permissions' => [
        'ingredients' => 'crud',
        'units' => 'crud',
        'suppliers' => 'crud',
        'purchases' => 'crud',
        'transfers' => 'crud',
        'stock.adjust',
        'purchases.receive',
        'transfers.receive',
    ],
    'labels' => ['ingredients' => 'ingredients and recipes', 'units' => 'units', 'suppliers' => 'suppliers', 'purchases' => 'purchases', 'transfers' => 'stock transfers'],
    'descriptions' => [
        'stock.adjust' => 'Record waste, counts and stock corrections',
        'purchases.receive' => 'Receive purchases into stock',
        'transfers.receive' => 'Send and receive stock transfers',
    ],
    'notifications' => ['stock.low' => 'An ingredient reaches its reorder level'],
    'settings' => [
        'inventory.allow_negative' => ['type' => 'bool', 'default' => true, 'label' => 'Allow stock to go below zero (sales always deduct; this blocks manual changes)'],
        'inventory.restock_on_refund' => ['type' => 'bool', 'default' => false, 'label' => 'Put ingredients back after a full refund'],
    ],
    'grants' => [
        'manager' => '*',
        'inventory' => '*',
        // Kitchen can adjust stock (e.g. as it runs out) but doesn't open the Inventory resource.
        'kitchen' => ['stock.adjust'],
        'accountant' => ['ingredients.viewAny', 'purchases.viewAny', 'purchases.view', 'purchases.export', 'suppliers.viewAny'],
    ],
];
