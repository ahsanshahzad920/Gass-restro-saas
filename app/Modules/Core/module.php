<?php

declare(strict_types=1);

// Always on. The foundation every other module relies on (W1).
$owned = ['roles.viewAny', 'roles.view', 'roles.create', 'roles.update', 'roles.delete', 'roles.restore', 'roles.export', 'roles.import', 'data.export', 'billing.manage'];

$all = [];
foreach (['branches', 'staff', 'roles', 'taxes', 'reasons'] as $resource) {
    foreach (['viewAny', 'view', 'create', 'update', 'delete', 'restore', 'export', 'import'] as $ability) {
        $all[] = "{$resource}.{$ability}";
    }
}
$custom = ['staff.pin.set', 'staff.pin.unlock', 'staff.sessions.revoke', 'settings.edit', 'localization.edit', 'activity.view', 'logins.view', 'media.view', 'data.export', 'notifications.edit', 'billing.manage'];

return [
    'key' => 'core',
    'label' => 'Core',
    'area' => 'settings',
    'core' => true,
    'permissions' => [
        'branches' => 'crud',
        'staff' => 'crud',
        'roles' => 'crud',
        'taxes' => 'crud',
        'reasons' => 'crud',
        ...$custom,
    ],
    'labels' => ['branches' => 'branches', 'staff' => 'staff', 'roles' => 'roles', 'taxes' => 'taxes', 'reasons' => 'reason codes'],
    'descriptions' => [
        'staff.pin.set' => 'Set or change a POS PIN for staff',
        'staff.pin.unlock' => 'Unlock a POS PIN after too many wrong tries',
        'staff.sessions.revoke' => 'Sign a person out of every device',
        'settings.edit' => 'Change restaurant and branch settings',
        'localization.edit' => 'Change languages, timezone, formats and currency',
        'activity.view' => 'Read the activity log',
        'logins.view' => 'Read the sign-in log',
        'media.view' => 'See storage use',
        'data.export' => 'Download a full copy of the restaurant data',
        'notifications.edit' => 'Change how the restaurant sends notifications',
        'billing.manage' => 'Change the plan, pay and download invoices',
    ],
    'grants' => [
        'manager' => array_values(array_diff([...$all, ...$custom], $owned)),
        'accountant' => ['taxes.viewAny', 'taxes.view', 'taxes.export', 'branches.viewAny', 'branches.view', 'activity.view'],
        'inventory' => ['branches.viewAny'],
    ],
    'notifications' => [
        'export.ready' => 'An export I asked for is ready',
        'staff.joined' => 'Someone accepted an invitation',
    ],
    'settings' => [
        'taxes.inclusive' => ['type' => 'bool', 'default' => false, 'label' => 'Prices include tax'],
        'taxes.rounding' => ['type' => 'enum', 'options' => ['line', 'order'], 'default' => 'line', 'label' => 'Round tax'],
        'orders.reference_prefix' => ['type' => 'string', 'default' => 'ORD', 'max' => 6, 'label' => 'Order reference prefix'],
        'ordering.scheduled_when_closed' => ['type' => 'bool', 'default' => true, 'label' => 'Take scheduled orders while closed', 'help' => 'While you are closed, let guests pre-order for your next open slots. Turn off to show “We’re closed” with the next opening time instead.'],
        'locale.content_languages' => ['type' => 'list', 'default' => ['en'], 'page' => 'localization', 'label' => 'Content languages'],
        'locale.date_format' => ['type' => 'enum', 'options' => ['d/m/Y', 'm/d/Y', 'Y-m-d', 'd M Y'], 'default' => 'd/m/Y', 'page' => 'localization', 'label' => 'Date format'],
        'locale.time_format' => ['type' => 'enum', 'options' => ['H:i', 'g:i a'], 'default' => 'g:i a', 'page' => 'localization', 'label' => 'Time format'],
        'money.position' => ['type' => 'enum', 'options' => ['before', 'after'], 'default' => 'before', 'page' => 'localization', 'label' => 'Currency symbol position'],
        'money.decimals' => ['type' => 'enum', 'options' => ['auto', '0', '1', '2', '3'], 'default' => 'auto', 'page' => 'localization', 'label' => 'Decimal places shown'],
        'money.thousands' => ['type' => 'enum', 'options' => ['comma', 'dot', 'space', 'none'], 'default' => 'comma', 'page' => 'localization', 'label' => 'Thousands separator'],
        'money.show_code' => ['type' => 'bool', 'default' => false, 'page' => 'localization', 'label' => 'Show currency code (A$, US$, C$)'],
        'security.failed_login_alert' => ['type' => 'int', 'default' => 5, 'min' => 3, 'max' => 50, 'label' => 'Email the owner after this many failed sign-ins in 15 minutes'],
    ],
];
