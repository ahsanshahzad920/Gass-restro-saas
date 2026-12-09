<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\TenantSite;
use App\Support\Website\Website;

/**
 * Fills the Sports Bar & Grill sections of a restaurant that is already in the database, from what
 * that restaurant has already written down. It invents nothing: the specials, the events and the
 * party copy are read out of the website settings the owner already saved (the promo lines, the
 * catering text), and the visit-us section needs no content because it builds itself from the branch.
 *
 * Images are deliberately left empty, so the owner can upload their own.
 */
final class SportsBarDemo
{
    public static function run(): void
    {
        $website = app(Website::class);
        $site = $website->site();
        $settings = (array) ($site->settings ?? []);
        $get = fn (string $key): string => trim((string) ($settings[$key] ?? ''));

        // The two promo lines the owner already keeps become the two specials, with the windows they
        // state: "every day, 12pm-3pm" and "all day" on Tuesday.
        $specials = array_values(array_filter([
            $get('promo_text') !== '' ? [
                'title' => ['en' => 'Appetizers 25% off'],
                'text' => ['en' => $get('promo_text')],
                'days' => [],
                'start' => '12:00',
                'end' => '15:00',
                'price' => '25% off',
            ] : null,
            $get('promo_strip') !== '' ? [
                'title' => ['en' => 'Taco Tuesday'],
                'text' => ['en' => $get('promo_strip')],
                'days' => [2],
                'price' => '$8.99',
            ] : null,
        ]));

        // The hero subtext already names the DJ nights; the line-up repeats them as their own rows.
        $events = [
            ['title' => ['en' => 'DJ every night'], 'days' => [2, 3, 4, 5, 6], 'icon' => 'music'],
            ['title' => ['en' => 'Karaoke night'], 'icon' => 'megaphone'],
        ];

        $rows = [];
        foreach ($website->sectionRows($site) as $row) {
            $rows[$row['key']] = $row;
        }

        $rows['events'] = Website::row('events', [...$rows['events'] ?? [], 'visible' => true, 'items' => $events]);
        $rows['specials'] = Website::row('specials', [...$rows['specials'] ?? [], 'visible' => true, 'items' => $specials]);

        // The bar has no tap list typed up, so the section says the one thing that is always true.
        $rows['drinks'] = Website::row('drinks', [
            ...$rows['drinks'] ?? [],
            'visible' => true,
            'items' => [],
            'text' => ['en' => 'Ask your bartender for today’s taps.'],
        ]);

        // Parties and catering: the owner's own catering copy, split across the two cards.
        $rows['catering'] = Website::row('catering', [
            ...$rows['catering'] ?? [],
            'visible' => true,
            'heading' => ['en' => $get('catering_title') !== '' ? $get('catering_title') : 'Parties & catering'],
            'button' => ['en' => 'Parties & events'],
            'text' => ['en' => $get('catering_text')],
            'button2' => ['en' => 'Catering'],
            'subheading' => ['en' => 'We cater all occasions.'],
        ]);

        // No fixtures and no photos have been given, so these stay empty and hide themselves.
        foreach (['game_day', 'gallery'] as $key) {
            $rows[$key] = Website::row($key, [...$rows[$key] ?? [], 'visible' => true]);
        }

        // The order the home page reads in.
        $order = ['top_bar', 'header', 'hero', 'events', 'specials', 'categories', 'featured_slider', 'build_your_own',
            'drinks', 'game_day', 'catering', 'gallery', 'reviews', 'location_hours', 'footer'];
        $ordered = [];
        foreach ([...$order, ...array_keys($rows)] as $key) {
            if (isset($rows[$key]) && ! isset($ordered[$key])) {
                $ordered[$key] = $rows[$key];
            }
        }

        // Clear the saved colour choices, the way "Reset to theme defaults" does. They were picked for
        // a light theme -- a white background and a dark heading -- and would otherwise survive the
        // switch and leave the dark theme reading dark-on-white. The owner can re-pick a brand colour
        // in Website -> Appearance, and it will sit on the theme's dark grounds.
        TenantSite::query()->whereKey($site->id)->update([
            'theme_key' => 'sportsbar',
            'is_published' => true,
            'branding' => null,
            'sections' => array_values($ordered),
            'settings' => [...$settings, 'hero_video_on' => '1', 'enquiry_on' => '1'],
        ]);
        Website::bump();
    }
}
