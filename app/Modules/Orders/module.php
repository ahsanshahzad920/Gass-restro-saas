<?php

declare(strict_types=1);

return [
    'key' => 'orders',
    'label' => 'Orders & Payments',
    'group' => 'Operations',
    'requires' => ['catalog'],
    'permissions' => [
        'orders' => 'crud',
        'payments' => 'crud',
        'orders.status',
        'orders.cancel',
        'orders.refund',
        'finance.view',
        'finance.close',
    ],
    'labels' => ['orders' => 'orders', 'payments' => 'payments'],
    'descriptions' => [
        'orders.status' => 'Move orders to the next step',
        'orders.cancel' => 'Cancel orders',
        'orders.refund' => 'Refund payments',
        'finance.view' => 'See daily finances',
        'finance.close' => 'Close the day with a cash count',
    ],
    'notifications' => ['orders.new_online' => 'A new online or table order arrives'],
    'grants' => [
        'manager' => '*',
        'cashier' => ['orders.viewAny', 'orders.view', 'orders.create', 'orders.status', 'payments.viewAny', 'payments.create'],
        'waiter' => ['orders.viewAny', 'orders.view', 'orders.create', 'orders.status'],
        // Kitchen works the KDS only (gated by kds.use/kds.bump); it needs no Orders resource access,
        // so the Orders rail item stays hidden for them.
        'accountant' => ['orders.viewAny', 'orders.view', 'orders.export', 'payments.viewAny', 'payments.view', 'payments.export', 'finance.view'],
    ],
];
