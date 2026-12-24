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
        // Front-of-house: manage customers only. Discounts/vouchers/promotions, gift-card batches and
        // loyalty tiers are owner/manager config — the POS reads them without the admin resources.
        'cashier' => ['customers.viewAny', 'customers.view', 'customers.create', 'customers.update'],
        'waiter' => ['customers.viewAny', 'customers.create'],
        'accountant' => ['customers.viewAny', 'customers.export', 'giftcards.viewAny', 'giftcards.export', 'loyalty.viewAny', 'discounts.viewAny'],
    ],
];
