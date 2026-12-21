<?php

declare(strict_types=1);

/**
 * Static copy for the Dine In marketing landing page (central domain).
 * Pricing, templates and showcase restaurants come from the database; the lists below are plain text.
 */
return [

    // "Works with" marquee row under the hero.
    'logos' => ['Stripe', 'PayPal', 'Uber Eats', 'DoorDash', 'Google Maps', 'WhatsApp'],

    // Frequently asked questions (first one is shown open).
    'faqs' => [
        ['Is there a free trial?', 'Yes. Every plan starts with a 14-day free trial and no card is needed to start.'],
        ['Do you take a commission on orders?', 'No. You pay one flat monthly or yearly price, and customer payments go straight to your own Stripe or PayPal account.'],
        ['Can I use my own domain?', 'Yes. Connect a domain you already own, or start on a free Dine In web address.'],
        ['Can I change or cancel my plan?', 'Yes. Upgrade, downgrade or cancel any time from your dashboard.'],
        ['How can I pay?', 'By card through Stripe or by PayPal, monthly or yearly.'],
        ['What happens to my data if my plan ends?', 'Your menu and order history are kept, so you can pick up where you left off if you come back.'],
    ],

    // Fallback plans, used only when no active plan exists in the database.
    'fallback_plans' => [
        ['name' => 'Starter', 'description' => 'Your menu online and ready-to-go ordering.', 'usd' => 80, 'aud' => 124, 'popular' => false,
            'features' => ['Menu, modifiers and photos', 'Online ordering, pickup and delivery', 'Restaurant website with themes', 'Table reservations'],
            'excluded' => ['Point of sale and kitchen display', 'Floor plans and QR table ordering']],
        ['name' => 'Growth', 'description' => 'Run the whole restaurant from one place.', 'usd' => 200, 'aud' => 310, 'popular' => true,
            'features' => ['Menu, modifiers and photos', 'Online ordering, pickup and delivery', 'Restaurant website with themes', 'Table reservations', 'Point of sale and kitchen display', 'Floor plans and QR table ordering'],
            'excluded' => []],
        ['name' => 'Pro', 'description' => 'Several branches, stock control and loyalty on top.', 'usd' => 350, 'aud' => 543, 'popular' => false,
            'features' => ['Everything in Growth', 'Several branches', 'Stock and recipes', 'Loyalty and gift cards', 'Advanced reports'],
            'excluded' => []],
    ],
];
