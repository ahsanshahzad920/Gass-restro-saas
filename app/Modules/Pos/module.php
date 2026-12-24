<?php

declare(strict_types=1);

return [
    'key' => 'pos',
    'label' => 'Point of Sale',
    'group' => 'POS',
    'requires' => ['orders'],
    'permissions' => [
        'registers' => 'crud',
        'printers' => 'crud',
        'register.open',
        'register.close',
        'cash.move',
        'pos.discount.override',
        'kds.use',
        'kds.bump',
    ],
    'labels' => ['registers' => 'registers', 'printers' => 'printers and print agents'],
    'descriptions' => [
        'register.open' => 'Open a register with a float',
        'register.close' => 'Close a register with a cash count',
        'cash.move' => 'Put cash in or take it out of a drawer',
        'pos.discount.override' => 'Give a manual discount at the till',
        'kds.use' => 'Use the kitchen screen',
        'kds.bump' => 'Mark kitchen items and orders ready',
    ],
    'settings' => [
        'kds.delay_minutes' => ['type' => 'int', 'default' => 15, 'min' => 1, 'max' => 120, 'scope' => 'branch', 'label' => 'Kitchen ticket is late after (minutes)'],
        'kds.sound' => ['type' => 'bool', 'default' => true, 'scope' => 'branch', 'label' => 'Kitchen screen plays a sound for new orders'],
        'pos.require_pin' => ['type' => 'bool', 'default' => true, 'scope' => 'branch', 'label' => 'Staff sign in to the POS with their PIN'],
        'pos.new_ui' => ['type' => 'bool', 'default' => false, 'scope' => 'branch', 'label' => 'Use the rebuilt 3-panel POS (preview)'],
        'pos.service_charge_pct' => ['type' => 'int', 'default' => 0, 'min' => 0, 'max' => 30, 'scope' => 'branch', 'label' => 'Service charge added to dine-in orders (%)'],
    ],
    'grants' => [
        'manager' => '*',
        'cashier' => ['registers.viewAny', 'register.open', 'register.close', 'cash.move'],
        // Waiter has no till duties — no registers, register sessions or cash movements.
        'kitchen' => ['kds.use', 'kds.bump'],
    ],
];
