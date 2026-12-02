<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\PublishStatus;
use App\Models\Faq;
use App\Models\LandingSection;
use App\Models\Page;
use Illuminate\Database\Seeder;

/**
 * Starting copy for the landing page and FAQ. It only describes what the product does; there are no
 * customer numbers, quotes or logos (testimonials stay empty until real ones are added and switched on).
 * Rows already edited on Platform > Landing page are never overwritten.
 */
class LandingSeeder extends Seeder
{
    public function run(): void
    {
        $sections = [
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
            'footer' => ['subtitle' => 'Online ordering, POS and websites for independent restaurants.'],
        ];

        $sort = 0;
        foreach ($sections as $key => $content) {
            LandingSection::query()->firstOrCreate(['key' => $key], ['content' => $content, 'is_visible' => true, 'sort' => $sort += 10]);
        }

        $this->polish();

        if (Faq::query()->where('group', 'landing')->exists()) {
            return;
        }

        $faqs = [
            ['Is there a free trial?', 'Yes. Every plan starts with a free trial and you do not need a card to start. Choose how to pay from Plan & billing before the trial ends.'],
            ['Do you take a commission on orders?', 'No. You pay the plan price only. Online orders are paid into your own Stripe or PayPal account, so their normal processing fees apply.'],
            ['Can I use my own domain?', 'Yes. Your site starts on a free web address with us, and you can connect a domain you own. We check the DNS and set up the security certificate.'],
            ['Can I change or cancel my plan?', 'Yes, any time from Plan & billing. Upgrades apply straight away; downgrades and cancellations apply at the end of the period you have paid for.'],
            ['How can I pay?', 'By card through Stripe or with PayPal, monthly or yearly. Yearly plans cost the same as ten months.'],
            ['What happens to my data if my plan ends?', 'Nothing is deleted. Your restaurant is paused until a plan is paid again, and you can download a full copy of your data at any time.'],
        ];
        foreach ($faqs as $i => [$q, $a]) {
            Faq::query()->create(['group' => 'landing', 'question' => ['en' => $q], 'answer' => ['en' => $a], 'is_visible' => true, 'sort' => ($i + 1) * 10]);
        }
    }

    /**
     * Template cards, showcase rows, the integrations band, the features heading and the company and legal
     * pages. Screenshots are linked by `php artisan landing:capture-themes`. Existing edits are kept.
     */
    private function polish(): void
    {
        $templates = LandingSection::query()->where('key', 'templates')->first();
        if ($templates !== null && empty($templates->content['items'])) {
            $templates->forceFill(['content' => $templates->content + ['items' => [
                ['key' => 'heritage', 'title' => 'Spice & Heritage', 'text' => 'Warm orange and white for curry houses, desi, African and Middle-Eastern kitchens. Big food photos, category tiles and one-tap ordering.'],
                ['key' => 'dessert', 'title' => 'Dessert & Ice Cream', 'text' => 'Playful pastels for gelato, dessert and shake bars, with a build-your-own sundae ordering flow.'],
                ['key' => 'fastfood', 'title' => 'Fast Food', 'text' => 'Bold and fast for burgers, chicken and pizza: combo deals, one-tap add and meal upsells.'],
            ]]])->save();
        }

        LandingSection::query()->firstOrCreate(['key' => 'showcase'], ['is_visible' => true, 'sort' => 25, 'content' => [
            'eyebrow' => 'See it in action',
            'title' => 'One system from the first click to the kitchen',
            'items' => [
                ['key' => 'ordering', 'title' => 'Online ordering on your own website', 'text' => "Customers order and pay on your site, not a marketplace\nPickup, delivery and dine-in with one menu\nChoices, extras and set meals priced correctly"],
                ['key' => 'pos', 'title' => 'POS and kitchen display in sync', 'text' => "Online and counter orders land on the same kitchen screen\nTickets move from new to ready with one tap\nNo re-typing orders from a tablet"],
                ['key' => 'qr', 'title' => 'QR table ordering and call-waiter', 'text' => "A QR code on every table opens your menu for that table\nGuests order more rounds without waiting\nOne tap calls a waiter to the table"],
            ],
        ]]);

        LandingSection::query()->firstOrCreate(['key' => 'integrations'], ['is_visible' => true, 'sort' => 15, 'content' => [
            'title' => 'Works with',
            'items' => [['title' => 'Stripe'], ['title' => 'PayPal'], ['title' => 'Uber Eats'], ['title' => 'DoorDash'], ['title' => 'Google Maps'], ['title' => 'WhatsApp']],
        ]]);

        $features = LandingSection::query()->where('key', 'features')->first();
        if ($features !== null && ($features->content['title'] ?? '') === 'Built for the way restaurants work') {
            $features->forceFill(['content' => ['title' => 'And everything else you need', 'eyebrow' => 'Everything in one place'] + $features->content])->save();
        }

        $footer = LandingSection::query()->where('key', 'footer')->first();
        if ($footer !== null && empty($footer->content['items'])) {
            $footer->forceFill(['content' => $footer->content + ['items' => [['title' => 'About', 'text' => '/p/about'], ['title' => 'Contact', 'text' => '/p/contact'], ['title' => 'Blog', 'text' => '/blog']]]])->save();
        }

        $updated = now()->format('j F Y');
        $pages = [
            'about' => ['About us', "We build restaurant software for independent restaurants: an ordering website, POS, kitchen display, QR table ordering, reservations and loyalty in one place, for a flat monthly price.\n\nWe believe a restaurant should own its customers and its orders. That is why we take no commission on orders and why every restaurant can download all of its data at any time.\n\nQuestions or ideas? Use the contact page and a person will reply."],
            'contact' => ['Contact', "We read every message. Email our support team at the address below and we usually reply within one business day.\n\nIf you already have a restaurant with us, include your restaurant's web address so we can find it quickly."],
            'terms' => ['Terms of Service', <<<MD
*Draft. Last updated {$updated}. Have it reviewed by a lawyer before relying on it.*

## 1. Who we are
These terms are an agreement between you (the restaurant business that signs up) and us, the operator of this platform. By creating an account you accept them.

## 2. The service
We provide software to run an online ordering website, point of sale, kitchen display, reservations, loyalty and related tools ("the Service"). Features depend on the plan you choose.

## 3. Your account
You must give accurate details, keep your password and two-factor authentication safe, and are responsible for what happens under your account and your staff accounts.

## 4. Plans, trials and billing
- Plans are billed monthly or yearly in advance, in US dollars (USD) or Australian dollars (AUD) as shown at checkout.
- Payments are processed by Stripe or PayPal. We do not store full card numbers.
- A free trial ends on the date shown in your account. Unless you add a payment method and choose a plan, the restaurant is paused when the trial ends.
- Prices may change. We give at least 30 days' notice by email before a new price applies to your next renewal.
- Taxes such as GST or sales tax are added where the law requires.

## 5. Failed payments
If a renewal payment fails we email you and retry. If it is still unpaid after the grace period shown in your account, the plan ends and the restaurant is paused. Your data is not deleted.

## 6. Cancellation
You can cancel at any time from **Plan & billing**. Cancellation takes effect at the end of the period you have paid for. See our Refund & Cancellation Policy.

## 7. Your content and your customers
You own your menu, photos, customer data and orders. You give us permission to host and display them only to provide the Service. You are responsible for your prices, food safety information, allergens, taxes and compliance with the laws that apply to your restaurant.

## 8. Payments to your restaurant
Money your customers pay for orders goes to your own payment account (for example Stripe or PayPal) under that provider's terms. We take no commission on your orders.

## 9. Acceptable use
Do not use the Service for anything unlawful, to send spam, to break the security of the Service or to resell it without our written agreement.

## 10. Availability and changes
We work to keep the Service available but cannot promise it will never be interrupted. We may improve or change features; we will not remove a core feature of a paid plan during a period you have paid for.

## 11. Liability
Nothing in these terms excludes rights you have under consumer law that cannot be excluded, including the Australian Consumer Law. Otherwise, our total liability is limited to the fees you paid us in the 12 months before the claim.

## 12. Ending the agreement
We may suspend or end an account that breaks these terms, after notice where reasonable. You can export your data before your account is closed.

## 13. Contact
Questions about these terms: use the contact page.
MD],
            'privacy' => ['Privacy Policy', <<<MD
*Draft. Last updated {$updated}. Have it reviewed by a lawyer before relying on it.*

## What we collect
- **Restaurant owners and staff:** name, email, phone, password (stored hashed), sign-in history and two-factor settings.
- **Billing:** plan, invoices and payment status. Card and PayPal details are held by Stripe and PayPal, not by us.
- **Your restaurant's customers:** the details your customers give when they order, book or join loyalty. You decide what is collected and we process it on your behalf.
- **Technical data:** IP address, browser and essential cookies needed to keep you signed in and secure.

## Why we use it
To provide and secure the Service, take subscription payments, send account and billing emails, answer support requests and meet legal obligations. We do not sell personal information.

## Who we share it with
Service providers that help us run the Service, such as hosting, email delivery, Stripe and PayPal, only for that purpose. We may disclose information when the law requires it.

## Where it is stored and for how long
We keep account data while your account is open and for as long as needed for tax and legal records afterwards. Restaurant data can be exported at any time and is deleted after an account is closed, except where we must keep it by law.

## Your choices
You can see and update your details in your account, download your restaurant data and ask us to delete your account. Australian residents may also contact the Office of the Australian Information Commissioner.

## Contact
Privacy questions: use the contact page.
MD],
            'refunds' => ['Refund & Cancellation Policy', <<<MD
*Draft. Last updated {$updated}. Have it reviewed by a lawyer before relying on it.*

## Free trial
Every plan starts with a free trial. You are not charged during the trial.

## Cancelling
Cancel any time from **Plan & billing**. Your plan keeps working until the end of the period you have paid for and is not renewed after that. You can resume before that date.

## Refunds
- **Monthly plans:** payments are not refunded for part of a month.
- **Yearly plans:** if you cancel within 14 days of a yearly payment, we refund it in full. After that, yearly payments are not refunded for unused months.
- **Mistakes and outages:** if you were charged in error, or a serious problem on our side stopped you using the Service, contact us and we will put it right, including a refund where appropriate.
- Nothing in this policy limits rights you have under consumer law, including the Australian Consumer Law.

## How refunds are paid
Refunds go back to the original payment method through Stripe or PayPal, in the currency you paid (USD or AUD). Banks usually take 5 to 10 business days to show them.

## Changing plans
Upgrades apply immediately; you pay the difference for the rest of the current period. Downgrades apply at the next renewal.

## Contact
Billing questions: use the contact page.
MD],
        ];

        foreach ($pages as $slug => [$title, $body]) {
            Page::query()->firstOrCreate(['slug' => $slug], ['title' => ['en' => $title], 'body' => ['en' => $body], 'status' => PublishStatus::Published->value, 'is_system' => true]);
        }
    }
}
