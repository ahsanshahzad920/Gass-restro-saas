<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\Branch;
use App\Models\GalleryImage;
use App\Models\MenuItem;
use App\Models\OpeningHour;
use App\Models\SiteBlock;
use App\Models\SitePost;
use App\Models\SitePostCategory;
use App\Models\TenantPage;
use App\Models\TenantSite;

/**
 * Baobab Table's public website: on, Masala theme, with African dish content written for the demo.
 * Photos are left out on purpose; the themes draw their own plate illustration instead.
 */
final class WebsiteDemo
{
    public static function run(): void
    {
        if (SiteBlock::query()->exists()) {
            return;
        }

        TenantSite::query()->firstOrCreate([])->update([
            'is_published' => true,
            'theme_key' => 'heritage',
            'tagline' => ['en' => 'West, East and Southern African cooking, from the coals to your table'],
            'about' => ['en' => "Baobab Table started as a Sunday supper for friends in a Fitzroy backyard. Today two kitchens cook the dishes we grew up with: smoky jollof, slow doro wat, nyama choma straight off the coals.\n\nWe buy from local growers, grind our own spice blends and make every sauce in house."],
            'social_links' => ['instagram' => 'https://instagram.com/', 'facebook' => 'https://facebook.com/'],
            'settings' => [
                'email' => 'hello@baobab.example', 'phone' => '+61 3 9000 1234', 'address' => '12 Brunswick St, Fitzroy VIC 3065',
                'delivery_note' => 'Free delivery over A$60 within 5 km', 'promo_text' => 'Use code KARIBU for 10% off your first order',
                'whatsapp' => '+61 400 000 000', 'years' => '12', 'map_query' => 'Brunswick St, Fitzroy VIC',
                'seo_title' => 'Baobab Table · African kitchen in Fitzroy & Footscray',
                'seo_description' => 'Jollof, doro wat, nyama choma and more. Order online or book a table in Fitzroy or Footscray.',
            ],
        ]);

        // Product extras for the themed cards.
        $extras = [
            'Jollof rice with chicken' => ['is_featured' => true, 'spice_level' => 2, 'is_veg' => false, 'is_halal' => true, 'serves' => 1, 'compare_at_minor' => 3200],
            'Doro wat' => ['is_featured' => true, 'spice_level' => 3, 'is_veg' => false, 'serves' => 2],
            'Egusi with pounded yam' => ['spice_level' => 1, 'is_veg' => true, 'serves' => 1],
            'Nyama choma platter' => ['is_featured' => true, 'spice_level' => 1, 'is_veg' => false, 'is_halal' => true, 'serves' => 2, 'compare_at_minor' => 3990],
            'Bunny chow' => ['spice_level' => 2, 'is_veg' => true, 'serves' => 1],
            'Peri-peri half chicken' => ['is_featured' => true, 'spice_level' => 3, 'is_veg' => false, 'is_halal' => true, 'serves' => 1],
            'Puff-puff' => ['is_veg' => true, 'serves' => 3, 'compare_at_minor' => 1300],
            'Malva pudding' => ['is_veg' => true, 'contains_note' => 'Contains dairy, egg and gluten'],
            'Coconut chin-chin' => ['is_veg' => true, 'contains_note' => 'Contains gluten; made where nuts are used'],
        ];
        $items = [];
        foreach (MenuItem::query()->get() as $item) {
            $name = $item->getTranslation('name', 'en');
            if (isset($extras[$name])) {
                $item->forceFill($extras[$name])->save();
            }
            $items[$name] = $item->id;
        }

        $slides = [
            ['Smoky jollof, the way Lagos makes it', 'Party rice cooked over wood, with grilled chicken and sweet plantain.', 'Jollof rice with chicken', 'From the pot'],
            ['Nyama choma, straight off the coals', 'Goat grilled slowly over charcoal with ugali and kachumbari.', 'Nyama choma platter', 'Nairobi grill'],
            ['Doro wat for the table', 'Our slowest dish: chicken and egg in berbere, with fresh injera.', 'Doro wat', 'Sunday special'],
        ];
        foreach ($slides as $i => [$title, $text, $dish, $eyebrow]) {
            SiteBlock::query()->create(['type' => 'hero', 'title' => ['en' => $title], 'subtitle' => ['en' => $text], 'body' => ['en' => $eyebrow], 'meta' => ['menu_item_id' => $items[$dish] ?? null], 'sort' => $i]);
        }

        SiteBlock::query()->create(['type' => 'promo', 'title' => ['en' => '20% off the whole menu'], 'subtitle' => ['en' => 'Tuesday to Thursday, dine in or take away.'], 'meta' => ['badge' => 'Midweek feast'], 'sort' => 0]);
        SiteBlock::query()->create(['type' => 'promo', 'title' => ['en' => 'Family platter for Heritage Day'], 'subtitle' => ['en' => 'Jollof, suya, chapati and malva pudding for four.'], 'meta' => ['badge' => 'Limited time', 'coupon' => 'KARIBU'], 'ends_at' => now()->addDays(10)->setTime(21, 0), 'sort' => 1]);

        foreach ([['Amara Okafor', 'Owner and head chef', 'Grew up between Enugu and Melbourne; cooks her grandmother’s recipes.'], ['Kwame Mensah', 'General manager', 'Runs both dining rooms and the best playlist in Fitzroy.'], ['Tunde Bello', 'Grill chef', 'Keeper of the coals and the peri-peri.']] as $i => [$name, $role, $bio]) {
            SiteBlock::query()->create(['type' => 'team', 'title' => ['en' => $name], 'subtitle' => ['en' => $role], 'body' => ['en' => $bio], 'sort' => $i]);
        }

        foreach ([['Grace W.', 'Fitzroy regular', 'The doro wat tastes like my aunt’s in Addis. We come every month.', 5], ['Sipho N.', 'Footscray', 'Best bunny chow in Melbourne, and the ginger beer has real bite.', 5], ['Lena M.', 'Birthday dinner', 'Booked for twelve and the team made it easy. The platter disappeared.', 5], ['Daniel K.', 'Takeaway fan', 'Jollof arrives hot and smoky every time.', 4]] as $i => [$name, $from, $quote, $stars]) {
            SiteBlock::query()->create(['type' => 'testimonial', 'title' => ['en' => $name], 'subtitle' => ['en' => $from], 'body' => ['en' => $quote], 'meta' => ['rating' => $stars], 'sort' => $i]);
        }

        foreach ([['Do you have vegetarian dishes?', 'Yes. Egusi, bunny chow, puff-puff and our sides are vegetarian. Look for the green dot on the menu.'], ['Is the meat halal?', 'Our chicken and goat are halal certified. Dishes marked Halal on the menu use only halal meat.'], ['Can I book for a big group?', 'Book online for up to twelve guests. For more, call us and we will set up a platter menu.'], ['Do you deliver?', 'Yes, within 5 km of each branch. Delivery is free over A$60.'], ['How spicy is spicy?', 'One chilli is gentle, three chillies is serious. You can always ask for it milder.']] as $i => [$q, $a]) {
            SiteBlock::query()->create(['type' => 'faq', 'title' => ['en' => $q], 'body' => ['en' => $a], 'sort' => $i]);
        }

        $stories = SitePostCategory::query()->create(['name' => ['en' => 'Kitchen stories'], 'slug' => 'kitchen-stories']);
        $posts = [
            ['The great jollof debate', 'the-great-jollof-debate', 'Ghana or Nigeria? We cook both and let you decide.', '<p>Every West African family has an opinion about jollof. Ours is simple: <strong>smoke</strong> is everything.</p><h2>The base</h2><p>Tomato, pepper and onion are cooked down for an hour before the rice goes in.</p>'],
            ['Berbere, from scratch', 'berbere-from-scratch', 'Seventeen spices, toasted and ground every week.', '<p>Our berbere starts with dried chillies from a grower in Gippsland and ends in the doro wat.</p>'],
            ['Feeding the coals', 'feeding-the-coals', 'Why we still grill over charcoal.', '<p>Gas is easier. Charcoal tastes better. Tunde explains how the grill works on a busy Saturday.</p>'],
        ];
        foreach ($posts as $i => [$title, $slug, $excerpt, $body]) {
            SitePost::query()->create(['site_post_category_id' => $stories->id, 'title' => ['en' => $title], 'slug' => $slug, 'excerpt' => ['en' => $excerpt], 'body' => ['en' => $body], 'published_at' => now()->subDays(3 + $i * 9)]);
        }

        TenantPage::query()->firstOrCreate(['slug' => 'terms'], ['title' => ['en' => 'Terms of service'], 'body' => ['en' => '<p>Orders are confirmed when you receive an order number. Prices include GST.</p>'], 'is_published' => true, 'show_in_footer' => true, 'sort' => 0]);
        TenantPage::query()->firstOrCreate(['slug' => 'privacy'], ['title' => ['en' => 'Privacy'], 'body' => ['en' => '<p>We use your details only to handle your orders and bookings. We never sell them.</p>'], 'is_published' => true, 'show_in_footer' => true, 'sort' => 1]);

        foreach (['Dining room, Fitzroy', 'The charcoal grill', 'Jollof night', 'Injera on the griddle', 'Footscray terrace', 'Malva pudding'] as $i => $caption) {
            GalleryImage::query()->create(['caption' => ['en' => $caption], 'is_visible' => true, 'sort' => $i]);
        }

        foreach (Branch::query()->get() as $branch) {
            if (OpeningHour::query()->where('branch_id', $branch->id)->exists()) {
                continue;
            }
            foreach (range(1, 7) as $day) {
                OpeningHour::query()->create(['branch_id' => $branch->id, 'service' => 'all', 'weekday' => $day, 'opens_at' => $day === 1 ? '16:00' : '11:30', 'closes_at' => in_array($day, [5, 6], true) ? '23:00' : '22:00']);
            }
        }
    }
}
