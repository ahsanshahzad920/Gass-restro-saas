<?php

declare(strict_types=1);

return [
    'key' => 'website',
    'label' => 'Website',
    'group' => 'Website',
    'requires' => [],
    'permissions' => [
        'website' => 'crud',
        'website.design',
        'website.messages',
    ],
    'labels' => ['website' => 'website content (slides, banners, testimonials, team, gallery, blog, pages, FAQ)'],
    'descriptions' => [
        'website.design' => 'Choose the website theme, branding, sections and website settings',
        'website.messages' => 'Read contact messages and export newsletter subscribers',
    ],
    'notifications' => [
        'website.contact' => 'A contact message arrives from the website',
        'website.call_waiter' => 'A guest calls a waiter from a table',
    ],
    'grants' => [
        'manager' => '*',
        'waiter' => [],
    ],
];
