<?php

declare(strict_types=1);

return [
    'key' => 'catalog',
    'label' => 'Menu & Catalog',
    'group' => 'Menu & Catalog',
    'permissions' => [
        'menus' => 'crud',
        'categories' => 'crud',
        'products' => 'crud',
        'options' => 'crud',
        'products.soldout',
    ],
    'labels' => ['menus' => 'menus', 'categories' => 'categories', 'products' => 'products', 'options' => 'option groups'],
    'descriptions' => ['products.soldout' => 'Mark products sold out or back on sale'],
    'grants' => [
        'manager' => '*',
        'cashier' => ['products.viewAny', 'products.soldout'],
        'waiter' => ['products.viewAny', 'products.soldout'],
        'kitchen' => ['products.viewAny', 'products.soldout'],
        'inventory' => ['products.viewAny', 'products.view'],
    ],
];
