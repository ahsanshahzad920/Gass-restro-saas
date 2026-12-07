<?php

declare(strict_types=1);

namespace App\Support\Website;

use App\Models\MenuItem;
use Carbon\CarbonImmutable;

/**
 * Badges for a dish, only from its own data: Popular (featured), New, Spicy, Vegetarian, Vegan, Halal,
 * Gluten-free and Contains nuts. Nothing random, nothing invented.
 */
final class ItemBadges
{
    private static ?CarbonImmutable $menuStart = null;

    private static ?int $menuTenant = null;

    /** @return list<array{key: string, label: string, icon: string, level?: int}> */
    public static function for(MenuItem $item): array
    {
        $tags = $item->relationLoaded('dietaryTags') ? $item->dietaryTags->pluck('key')->all() : [];
        $nuts = $item->relationLoaded('allergens') && $item->allergens->contains('key', 'nuts');
        $out = [];

        if ($item->is_featured) {
            $out[] = ['key' => 'popular', 'label' => __('Popular'), 'icon' => 'star'];
        }
        if (self::isNew($item)) {
            $out[] = ['key' => 'new', 'label' => __('New'), 'icon' => 'sparkles'];
        }
        if ($item->spice_level > 0) {
            $out[] = ['key' => 'spicy', 'label' => __('Spicy'), 'icon' => 'flame', 'level' => min(3, $item->spice_level)];
        }
        if (in_array('vegan', $tags, true)) {
            $out[] = ['key' => 'vegan', 'label' => __('Vegan'), 'icon' => 'leaf'];
        } elseif ($item->is_veg || in_array('vegetarian', $tags, true)) {
            $out[] = ['key' => 'veg', 'label' => __('Vegetarian'), 'icon' => 'leaf'];
        }
        if ($item->is_halal) {
            $out[] = ['key' => 'halal', 'label' => __('Halal'), 'icon' => 'badge-check'];
        }
        if (in_array('gluten_free', $tags, true)) {
            $out[] = ['key' => 'gf', 'label' => __('Gluten-free'), 'icon' => 'wheat'];
        }
        if ($nuts) {
            $out[] = ['key' => 'nuts', 'label' => __('Contains nuts'), 'icon' => 'triangle-alert'];
        }

        return $out;
    }

    /** Added in the last 30 days, and not part of the menu as it was first set up (a week's grace). */
    public static function isNew(MenuItem $item): bool
    {
        if ($item->created_at === null || $item->created_at->lt(now()->subDays(30))) {
            return false;
        }
        if (self::$menuTenant !== $item->tenant_id) {
            self::$menuTenant = $item->tenant_id;
            $first = MenuItem::query()->min('created_at');
            self::$menuStart = $first !== null ? CarbonImmutable::parse($first) : null;
        }

        return self::$menuStart !== null && $item->created_at->gt(self::$menuStart->addDays(7));
    }
}
