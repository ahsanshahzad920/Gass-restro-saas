<?php

declare(strict_types=1);

namespace App\Support\Platform;

/**
 * The starting copy of every landing page section. Seeded once by LandingSeeder; the landing page also
 * falls back to it for any section that has no row yet, so the page never renders empty.
 */
final class LandingDefaults
{
    /** @return array<string, array<string, mixed>> key => content, in page order */
    public static function sections(): array
    {
        return [
            'hero' => [
                'eyebrow' => 'For independent restaurants',
                'title' => 'Your own ordering website, POS and loyalty. No commission.',
                'subtitle' => 'Publish your menu on your own website, take pickup, delivery and table orders, run the kitchen screen and reward regulars, all for one flat monthly price.',
                'cta_label' => 'Start free trial', 'cta_url' => '/signup',
                'secondary_label' => 'See pricing', 'secondary_url' => '#pricing',
                'items' => [['title' => '14-day free trial'], ['title' => 'No card needed to start'], ['title' => 'Cancel any time']],
            ],
            'how_it_works' => [
                'eyebrow' => 'How it works',
                'title' => 'Open for online orders in an afternoon',
                'items' => [
                    ['title' => 'Create your restaurant', 'text' => 'Pick a web address, your currency and a plan. The trial starts straight away.'],
                    ['title' => 'Add your menu and theme', 'text' => 'Import or type your dishes, add photos and choices, then choose a website template and your colours.'],
                    ['title' => 'Share your link and QR codes', 'text' => 'Customers order on your site or at the table. Orders land on the kitchen screen and the POS.'],
                ],
            ],
            'features' => [
                'eyebrow' => 'Everything in one place',
                'title' => 'Built for the way restaurants work',
                'items' => [
                    ['title' => 'Online ordering', 'text' => 'Pickup, delivery zones on your own website, paid online to your own payment account.', 'icon' => 'shopping-bag'],
                    ['title' => 'Restaurant website', 'text' => 'Themes made for food, your own domain, menus in several languages and search-friendly pages.', 'icon' => 'globe'],
                    ['title' => 'POS and kitchen display', 'text' => 'Take counter orders and send tickets to the kitchen screen or printers.', 'icon' => 'monitor'],
                    ['title' => 'QR table ordering', 'text' => 'Floor plans with a QR code per table, so guests order and pay from their phone.', 'icon' => 'qr-code'],
                    ['title' => 'Reservations', 'text' => 'Online bookings, a waitlist and table assignments in the same back office.', 'icon' => 'calendar'],
                    ['title' => 'Loyalty and gift cards', 'text' => 'Points, rewards, promotions and gift cards that bring customers back to you, not to a marketplace.', 'icon' => 'gift'],
                    ['title' => 'Stock and recipes', 'text' => 'Ingredients, recipes, suppliers and stock counts that update as dishes sell.', 'icon' => 'package'],
                    ['title' => 'Reports', 'text' => 'Sales, best sellers and order channels by day and branch.', 'icon' => 'chart-column'],
                    ['title' => 'Several branches', 'text' => 'One menu or one per branch, with staff roles and permissions for each location.', 'icon' => 'store'],
                ],
            ],
            'templates' => [
                'eyebrow' => 'Website templates',
                'title' => 'A website that looks like your restaurant',
                'subtitle' => 'Start from a template, then change colours, fonts, photos and sections. Switch templates any time without losing your menu.',
            ],
            'calculator' => [
                'eyebrow' => 'Commission calculator',
                'title' => 'How much do delivery-app commissions cost you?',
                'subtitle' => 'Put in your own numbers to compare what you pay in commission each month with a flat plan.',
                'items' => [['title' => 'orders', 'text' => '600'], ['title' => 'average', 'text' => '30'], ['title' => 'commission', 'text' => '30']],
            ],
            'pricing' => [
                'eyebrow' => 'Pricing',
                'title' => 'One flat price. Every order is yours.',
                'subtitle' => 'Every plan starts with a free trial. Pay monthly or yearly by card or PayPal.',
            ],
            'restaurants' => ['title' => 'Restaurants on the platform'],
            'testimonials' => ['title' => 'What owners say'],
            'faq' => ['title' => 'Questions, answered', 'subtitle' => 'Anything else? Email us and a person will reply.'],
            'blog' => ['title' => 'From the blog'],
            'cta' => [
                'title' => 'Ready to take orders on your own website?',
                'subtitle' => 'Start your free trial today. No card needed.',
                'cta_label' => 'Create your restaurant', 'cta_url' => '/signup',
            ],
            'footer' => ['subtitle' => 'Online ordering, POS and websites for independent restaurants.', 'items' => [['title' => 'About', 'text' => '/about'], ['title' => 'Contact', 'text' => '/contact'], ['title' => 'Blog', 'text' => '/blog']]],
        ];
    }
}
