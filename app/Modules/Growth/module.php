<?php

declare(strict_types=1);

return [
    'key' => 'growth',
    'label' => 'Customers & Growth',
    'group' => 'Customers & Growth',
    'requires' => ['orders'],
    'permissions' => [
        'customers' => 'crud',
        'discounts' => 'crud',
        'loyalty' => 'crud',
        'giftcards' => 'crud',
        'loyalty.adjust',
        'giftcards.adjust',
    ],
    'labels' => ['customers' => 'customers', 'discounts' => 'discounts, vouchers and promotions', 'loyalty' => 'loyalty programs', 'giftcards' => 'gift cards'],
    'descriptions' => [
        'loyalty.adjust' => 'Add or remove loyalty points by hand',
        'giftcards.adjust' => 'Change a gift card balance or void it',
    ],
    'grants' => [
        'manager' => '*',
        'cashier' => ['customers.viewAny', 'customers.view', 'customers.create', 'customers.update', 'discounts.viewAny', 'giftcards.viewAny', 'giftcards.create', 'loyalty.viewAny'],
        'waiter' => ['customers.viewAny', 'customers.view', 'customers.create'],
        'accountant' => ['customers.viewAny', 'customers.export', 'giftcards.viewAny', 'giftcards.export', 'loyalty.viewAny', 'discounts.viewAny'],
    ],
];
