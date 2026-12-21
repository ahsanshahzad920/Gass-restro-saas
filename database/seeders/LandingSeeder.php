<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\PublishStatus;
use App\Models\Faq;
use App\Models\LandingSection;
use App\Models\Page;
use App\Support\Platform\LandingDefaults;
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
        $sections = LandingDefaults::sections();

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
        // One card per website theme. Keep these in sync with resources/themes/*; the landing page also
        // appends any theme missing here, so a new theme still shows up even before it is given copy.
        $themeCards = [
            ['key' => 'heritage', 'title' => 'Spice & Heritage', 'text' => 'Warm orange and white for curry houses, desi, African and Middle-Eastern kitchens. Big food photos, category tiles and one-tap ordering.'],
            ['key' => 'dessert', 'title' => 'Dessert & Ice Cream', 'text' => 'Playful pastels for gelato, dessert and shake bars, with a build-your-own sundae ordering flow.'],
            ['key' => 'fastfood', 'title' => 'Fast Food', 'text' => 'Bold and fast for burgers, chicken and pizza: combo deals, one-tap add and meal upsells.'],
            ['key' => 'avenue', 'title' => 'Avenue', 'text' => 'A premium, editorial fine-dining look: a dark, layered hero, big food photography, warm ivory sections and terracotta buttons. For restaurants that want a refined, spacious feel.'],
            ['key' => 'bistro-classic', 'title' => 'Bistro Classic', 'text' => 'A classic upscale cafe: a dark, textured hero, serif headlines, dashed-border menu cards and muted gold accents. For bistros, cafes and fast-casual dining.'],
            ['key' => 'ember', 'title' => 'Ember', 'text' => 'Bold, warm fine dining: a full-bleed hero photo, uppercase condensed headlines, a deep wine-red band and a sticky a-la-carte menu. Confident and editorial.'],
            ['key' => 'sportsbar', 'title' => 'Sports Bar & Grill', 'text' => 'A night out, not a brochure: neon-lit near-black rooms, condensed headlines, scoreboard price chips and an optional hero video. For sports bars, pubs and grills.'],
        ];

        $templates = LandingSection::query()->where('key', 'templates')->first();
        if ($templates !== null) {
            $existing = collect($templates->content['items'] ?? [])->filter(fn ($i) => ! empty($i['key']));
            $have = $existing->pluck('key')->all();
            // Keep any cards an admin already has (and their order/edits); append themes not yet listed.
            $missing = collect($themeCards)->reject(fn ($card) => in_array($card['key'], $have, true))->values()->all();
            if ($existing->isEmpty() || $missing !== []) {
                $items = $existing->isEmpty() ? $themeCards : [...$existing->all(), ...$missing];
                $templates->forceFill(['content' => ['items' => array_values($items)] + $templates->content])->save();
            }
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

        // New marketing sections for the index landing page. Editable in Platform > Landing page.
        // Empty/absent rows fall back to the defaults baked into the page's JS/Blade, so the page always renders.
        LandingSection::query()->firstOrCreate(['key' => 'service'], ['is_visible' => true, 'sort' => 8, 'content' => [
            'cta_url' => '#features',
            'items' => [
                ['icon' => 'utensils', 'title' => 'Dine-in', 'text' => 'Tables, guests and their orders stay together from seat to bill.'],
                ['icon' => 'bag', 'title' => 'Pickup', 'text' => 'Customers order ahead and collect at the time you set.'],
                ['icon' => 'scooter', 'title' => 'Delivery', 'text' => 'Delivery zones and fees, with live status for the customer.'],
                ['icon' => 'qr', 'title' => 'QR ordering', 'text' => 'Guests scan the table code and order from your live menu.'],
            ],
        ]]);

        LandingSection::query()->firstOrCreate(['key' => 'flow'], ['is_visible' => true, 'sort' => 22, 'content' => ['items' => [
            ['icon' => 'qr', 'title' => 'Order placed', 'subtitle' => 'Website · QR · phone', 'heading' => 'From guest to order.', 'text' => 'Guests order from your own website, a table QR code or by phone — items, options and notes stay together.', 'checks' => "Website & QR ordering\nModifiers & notes\nPickup, delivery, dine-in"],
            ['icon' => 'card', 'title' => 'Payment', 'subtitle' => 'Online or at counter', 'heading' => "Paid before it's cooked.", 'text' => 'Online card payments or cash on pickup, recorded with the order automatically.', 'checks' => "Online card payments\nCash / pay at counter\nNo commission per order"],
            ['icon' => 'screen', 'title' => 'POS & order inbox', 'subtitle' => 'The counter', 'heading' => 'Every order in one place.', 'text' => 'New orders alert the counter instantly. Accept, set prep time and mix with walk-ins.', 'checks' => "Sound + visual alerts\nAccept / set prep time\nWalk-in orders in the same POS"],
            ['icon' => 'chef', 'title' => 'Kitchen', 'subtitle' => 'Display or printer', 'heading' => 'The kitchen knows first.', 'text' => 'Tickets go straight to the kitchen screen or printer with clear prep status.', 'checks' => "Kitchen display / printer\nPrep status\nReady notification"],
            ['icon' => 'bag', 'title' => 'Pickup & delivery', 'subtitle' => 'On its way', 'heading' => 'Customers always know where it is.', 'text' => "Status updates reach the customer from 'accepted' to 'ready' or 'on the way'.", 'checks' => "Live order status\nSMS / email updates\nDelivery zones & fees"],
            ['icon' => 'gift', 'title' => 'Loyalty', 'subtitle' => 'They come back', 'heading' => 'Every order brings them back.', 'text' => 'Points are credited automatically and redeemed on the next order.', 'checks' => "Auto points\nRewards at checkout\nRepeat-customer insights"],
            ['icon' => 'chart', 'title' => 'Reports', 'subtitle' => 'End of shift', 'heading' => 'Close the day with a clear picture.', 'text' => 'Sales, top items and the commission you saved — ready at end of shift.', 'checks' => "Daily sales\nBest-selling items\nCommission saved"],
        ]]]);

        LandingSection::query()->firstOrCreate(['key' => 'rush'], ['is_visible' => true, 'sort' => 24, 'content' => [
            'cta_label' => 'Explore the Dine In POS', 'cta_url' => '#pricing',
            'items' => [
                ['icon' => 'bell', 'title' => 'New orders, impossible to miss', 'text' => 'Sound and on-screen alerts the moment a website or QR order lands.'],
                ['icon' => 'hand', 'title' => 'Built for touch', 'text' => 'Large, clear buttons that work on a tablet behind a busy counter.'],
                ['icon' => 'grid', 'title' => 'Everything within reach', 'text' => 'Menu, customers, payments and order actions without digging through menus.'],
            ],
        ]]);

        LandingSection::query()->firstOrCreate(['key' => 'explore'], ['is_visible' => true, 'sort' => 30, 'content' => ['items' => [
            ['icon' => 'globe', 'title' => 'Ordering website', 'heading' => 'Your menu,<br>your website', 'text' => 'A branded ordering site on your own domain, with pickup, delivery and table orders, and no marketplace in between.', 'checks' => "Templates that match your brand\nYour own domain\nPickup, delivery & dine-in"],
            ['icon' => 'qr', 'title' => 'QR, tables & reservations', 'heading' => 'Scan, order,<br>done', 'text' => 'Each table gets a QR code that opens your live menu, and orders go straight to the kitchen with the table number.', 'checks' => "Per-table QR codes\nLive menu & sold-out items\nOrders tagged by table\nTable reservations"],
            ['icon' => 'monitor', 'title' => 'POS & kitchen', 'heading' => 'Counter and kitchen,<br>in sync', 'text' => 'Online and walk-in orders share one POS, and tickets reach the kitchen screen or printer instantly.', 'checks' => "One POS for every channel\nKitchen screen or printer\nPrep timers & status\nStock & recipe tracking"],
            ['icon' => 'bag', 'title' => 'Pickup & delivery', 'heading' => 'Every order, tracked<br>to the door', 'text' => 'Set pickup times, delivery zones and fees. Customers can follow their order from accepted to ready or on the way.', 'checks' => "Delivery zones & fees\nScheduled pickup\nLive order status"],
            ['icon' => 'users', 'title' => 'Customers & loyalty', 'heading' => 'Turn first orders<br>into regulars', 'text' => 'Every customer gets a profile and order history, and earns points on every order automatically.', 'checks' => "Customer profiles\nAutomatic points\nRewards at checkout\nGift cards & promotions"],
            ['icon' => 'chart', 'title' => 'Reports', 'heading' => 'Know your numbers<br>every night', 'text' => "Sales, best-selling items and the commission you didn't pay, all ready at the end of the shift.", 'checks' => "Daily & weekly sales\nBest-selling items\nCommission saved\nMultiple branches & staff roles"],
        ]]]);

        $footer = LandingSection::query()->where('key', 'footer')->first();
        if ($footer !== null && empty($footer->content['items'])) {
            $footer->forceFill(['content' => $footer->content + ['items' => [['title' => 'About', 'text' => '/about'], ['title' => 'Contact', 'text' => '/contact'], ['title' => 'Blog', 'text' => '/blog']]]])->save();
        }

        $updated = now()->format('j F Y');
        $pages = [
            'about' => ['About us', "We build restaurant software for independent restaurants: an ordering website, POS, kitchen display, QR table ordering, reservations and loyalty in one place, for a flat monthly price.\n\nWe believe a restaurant should own its customers and its orders. That is why we take no commission on orders and why every restaurant can download all of its data at any time.\n\nQuestions or ideas? Use the contact page and a person will reply."],
            'contact' => ['Contact', "We read every message and usually reply within one business day.\n\nIf you already have a restaurant with us, include your restaurant's web address so we can find it quickly."],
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
