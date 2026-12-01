<?php

declare(strict_types=1);

return [
    'key' => 'reservations',
    'label' => 'Reservations',
    'group' => 'Operations',
    'requires' => ['floors'],
    'permissions' => [
        'reservations' => 'crud',
        'waitlist' => 'crud',
        'reservations.analytics',
    ],
    'labels' => ['reservations' => 'reservations', 'waitlist' => 'waitlist'],
    'descriptions' => ['reservations.analytics' => 'See reservation analytics'],
    'notifications' => ['reservations.new' => 'A new reservation is made'],
    'settings' => [
        'reservations.enabled' => ['type' => 'bool', 'default' => true, 'scope' => 'branch', 'page' => 'reservations', 'label' => 'Take reservations'],
        'reservations.duration' => ['type' => 'int', 'default' => 90, 'min' => 15, 'max' => 480, 'scope' => 'branch', 'page' => 'reservations', 'label' => 'Default booking length (minutes)'],
        'reservations.slot_minutes' => ['type' => 'int', 'default' => 15, 'min' => 5, 'max' => 120, 'scope' => 'branch', 'page' => 'reservations', 'label' => 'Booking times every (minutes)'],
        'reservations.max_party' => ['type' => 'int', 'default' => 12, 'min' => 1, 'max' => 200, 'scope' => 'branch', 'page' => 'reservations', 'label' => 'Largest party that can book'],
        'reservations.lead_minutes' => ['type' => 'int', 'default' => 60, 'min' => 0, 'max' => 10080, 'scope' => 'branch', 'page' => 'reservations', 'label' => 'Online bookings at least this many minutes ahead'],
        'reservations.hours' => ['type' => 'json', 'default' => [], 'scope' => 'branch', 'page' => 'reservations', 'label' => 'Booking hours'],
    ],
    'grants' => [
        'manager' => '*',
        'waiter' => ['reservations.viewAny', 'reservations.view', 'reservations.create', 'reservations.update', 'waitlist.viewAny', 'waitlist.create', 'waitlist.update'],
        'cashier' => ['reservations.viewAny', 'reservations.view', 'waitlist.viewAny', 'waitlist.create', 'waitlist.update'],
    ],
];
