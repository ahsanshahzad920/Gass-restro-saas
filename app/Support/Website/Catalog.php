<?php

declare(strict_types=1);

namespace App\Support\Website;

use App\Filament\Restaurant\Concerns\Money;
use App\Models\Branch;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\OrderItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Products for the website, straight from the catalog. The whole active menu is shown at any hour;
 * ordering itself still follows menu schedules in the existing online order flow.
 */
final class Catalog
{
    /** @var Collection<int, MenuCategory>|null */
    private ?Collection $categories = null;

    /** @var Collection<int, MenuItem>|null */
    private ?Collection $items = null;

    /** @return Collection<int, MenuCategory> */
    public function categories(): Collection
    {
        return $this->categories ??= MenuCategory::query()->with('media')->where('is_active', true)->orderBy('sort')->orderBy('id')->get()
            ->filter(fn (MenuCategory $c): bool => $this->items()->contains('menu_category_id', $c->id))->values();
    }

    /** @return Collection<int, MenuItem> */
    public function items(): Collection
    {
        return $this->items ??= MenuItem::query()->with(['media', 'addonGroups.addons', 'variations', 'dietaryTags', 'allergens', 'menuCategory'])->withAvg(['reviews' => fn ($query) => $query->where('status', 'approved')], 'rating')->withCount(['reviews' => fn ($query) => $query->where('status', 'approved')])
            ->where('is_active', true)->whereHas('menuCategory', fn ($query) => $query->where('is_active', true))
            ->orderBy('sort')->orderBy('id')->limit(300)->get();
    }

    /** @return Collection<int, MenuItem> */
    public function featured(int $limit = 8): Collection
    {
        $base = $this->items()->where('is_featured', true);
        $base = $base->isEmpty() ? $this->items() : $base;

        // Prefer dishes that have a photo; only fall back to photo-less ones to reach the limit,
        // so the "special dishes" row does not lead with icon placeholders.
        $withPhoto = $base->filter(fn (MenuItem $i): bool => $i->photoUrl() !== null);

        return $withPhoto->merge($base->reject(fn (MenuItem $i): bool => $i->photoUrl() !== null))->take($limit)->values();
    }

    /**
     * Items with an old price: the active offers. Falls back to featured items.
     *
     * @return Collection<int, MenuItem>
     */
    public function specials(int $limit = 8): Collection
    {
        $offers = $this->items()->filter(fn (MenuItem $i): bool => (int) $i->compare_at_minor > $i->price_minor);

        return ($offers->isEmpty() ? $this->featured($limit) : $offers)->take($limit)->values();
    }

    /**
     * Items the owner picked in Website › Sections (comma-separated ids, kept in that order); else the fallback.
     *
     * @param  Collection<int, MenuItem>  $fallback
     * @return Collection<int, MenuItem>
     */
    public function picked(?string $ids, Collection $fallback): Collection
    {
        $picked = collect(explode(',', (string) $ids))->map(fn ($id) => (int) trim($id))->filter()->unique()
            ->map(fn (int $id): ?MenuItem => $this->items()->firstWhere('id', $id))->filter()->values();

        return $picked->isNotEmpty() ? $picked : $fallback;
    }

    /**
     * Automatic picks: real bestsellers first, then featured dishes.
     *
     * @return Collection<int, MenuItem>
     */
    public function popular(int $limit = 8): Collection
    {
        $best = collect($this->bestsellers())->map(fn (int $id): ?MenuItem => $this->items()->firstWhere('id', $id))->filter();

        return $best->merge($this->featured($limit))->unique('id')->take($limit)->values();
    }

    /** @return Collection<int, MenuItem> */
    public function inCategory(int $categoryId, int $limit = 8): Collection
    {
        return $this->items()->where('menu_category_id', $categoryId)->take($limit)->values();
    }

    public function find(?int $id): ?MenuItem
    {
        return $id === null ? null : $this->items()->firstWhere('id', $id);
    }

    public function price(int $minor): string
    {
        return Money::format($minor);
    }

    /** Opens the existing online order page with this item's options (or adds it straight away). */
    public function addUrl(MenuItem $item): string
    {
        // /menu shows the default online menu by itself.
        return route('tenant.site.menu', ['add' => $item->id]);
    }

    /**
     * Flavour or topping names from the item's options, for chips on dessert cards.
     *
     * @return list<string>
     */
    public function chips(MenuItem $item, int $limit = 4): array
    {
        $names = $item->variations->where('is_active', true)->pluck('name')
            ->merge($item->addonGroups->flatMap(fn ($group) => $group->addons->pluck('name')));

        return $names->filter()->map(fn ($n): string => (string) $n)->unique()->take($limit)->values()->all();
    }

    /** Website filter chips: diet keys (shown) and "free from" keys (exclude). */
    public const array FILTERS = ['v' => 'V', 'vg' => 'VG', 'gf' => 'GF', 'halal' => 'Halal', 'no-nuts' => 'No nuts', 'no-dairy' => 'No dairy', 'mild' => 'Mild', 'hot' => 'Hot'];

    /**
     * Badges for one dish: V, VG, GF, Halal and the allergens it contains.
     *
     * @return list<array{key: string, label: string}>
     */
    public function tags(MenuItem $item): array
    {
        $diet = $item->dietaryTags->pluck('key')->all();
        $tags = [];
        if (in_array('vegan', $diet, true)) {
            $tags[] = ['key' => 'vg', 'label' => 'VG'];
        }
        if (in_array('vegetarian', $diet, true) || in_array('vegan', $diet, true) || $item->is_veg === true) {
            $tags[] = ['key' => 'v', 'label' => 'V'];
        }
        if (in_array('gluten_free', $diet, true)) {
            $tags[] = ['key' => 'gf', 'label' => 'GF'];
        }
        if ($item->is_halal) {
            $tags[] = ['key' => 'halal', 'label' => __('Halal')];
        }
        foreach ($item->allergens as $allergen) {
            $tags[] = ['key' => 'has-'.$allergen->key, 'label' => match ($allergen->key) {
                'nuts' => __('Contains nuts'), 'dairy' => __('Dairy'), 'gluten' => __('Gluten'), default => (string) $allergen->getTranslation('name', app()->getLocale(), true),
            }];
        }

        return $tags;
    }

    /**
     * Dishes matching the chosen filter chips (works without JavaScript through ?diet=).
     *
     * @param  list<string>  $filters
     * @return Collection<int, MenuItem>
     */
    public function filtered(array $filters): Collection
    {
        return $this->items()->filter(function (MenuItem $item) use ($filters): bool {
            $keys = array_column($this->tags($item), 'key');
            foreach ($filters as $f) {
                $ok = match ($f) {
                    'v', 'vg', 'gf', 'halal' => in_array($f, $keys, true),
                    'no-nuts' => ! in_array('has-nuts', $keys, true),
                    'no-dairy' => ! in_array('has-dairy', $keys, true),
                    'mild' => $item->spice_level <= 1,
                    'hot' => $item->spice_level >= 2,
                    default => true,
                };
                if (! $ok) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    /**
     * What the item modal needs, as data on the card (the modal itself is drawn by website.js).
     *
     * @return array<string, mixed>
     */
    public function modalData(MenuItem $item): array
    {
        return [
            'id' => $item->id, 'name' => $item->name, 'about' => (string) $item->description, 'price' => $item->price_minor,
            'image' => $item->photoUrl(), 'glb' => $item->model_glb ? Storage::disk('public')->url($item->model_glb) : null,
            'tags' => array_column($this->tags($item), 'label'), 'note' => $item->contains_note,
            'sizes' => $item->variations->where('is_active', true)->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'price' => (int) $v->price_minor])->values()->all(),
            'groups' => $item->addonGroups->where('is_active', true)->reject(fn ($g) => SiteCart::isIncludes($g))->map(fn ($g) => [
                'id' => $g->id, 'name' => $g->name, 'min' => (int) $g->min_select, 'max' => (int) $g->max_select,
                'options' => $g->addons->where('is_active', true)->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'price' => (int) $a->price_minor])->values()->all(),
            ])->values()->all(),
        ];
    }

    /** @var list<int>|null */
    private ?array $bestsellers = null;

    /**
     * The 3 most-ordered dishes (at least 5 orders each); none on a new restaurant.
     *
     * @return list<int>
     */
    public function bestsellers(): array
    {
        // Only real sales count (at least 5 orders); featured dishes get their own "Popular" badge instead.
        return $this->bestsellers ??= OrderItem::query()->whereNotNull('menu_item_id')->selectRaw('menu_item_id, count(*) as n')
            ->groupBy('menu_item_id')->havingRaw('count(*) >= 5')->orderByDesc('n')->limit(3)->pluck('menu_item_id')->map(intval(...))->all();
    }

    /** The one badge a card shows: "-20%", "Bestseller", "New" or nothing. */
    public function badge(MenuItem $item): ?string
    {
        if ((int) $item->compare_at_minor > $item->price_minor) {
            return '-'.(int) round(100 - $item->price_minor * 100 / (int) $item->compare_at_minor).'%';
        }
        // The owner's own choice wins (Products → Website extras → Card badge).
        $manual = match ($item->badge) {
            'bestseller' => __('Bestseller'), 'new' => __('New'), 'chef' => __('Chef’s pick'), default => null,
        };
        if ($manual !== null || $item->badge === 'none') {
            return $manual;
        }
        if (in_array($item->id, $this->bestsellers(), true)) {
            return __('Bestseller');
        }

        // Never "New" on every dish of a freshly set-up menu.
        return ItemBadges::isNew($item) ? __('New') : null;
    }

    /**
     * What a set meal contains (an add-on group named "Includes…"), matched to catalog dishes for photos.
     *
     * @return array{parts: list<array{name: string, image: string|null}>, saving: int}
     */
    public function includes(MenuItem $item): array
    {
        $parts = [];
        $full = 0;
        foreach ($item->addonGroups->filter(fn ($g) => SiteCart::isIncludes($g))->take(1)->flatMap->addons as $addon) {
            $dish = $this->items()->first(fn (MenuItem $i) => mb_strtolower($i->getTranslation('name', 'en', false)) === mb_strtolower($addon->getTranslation('name', 'en', false)));
            $parts[] = ['name' => (string) $addon->name, 'image' => $dish?->photoUrl()];
            $full += $dish instanceof MenuItem ? $dish->price_minor : 0;
        }

        return ['parts' => $parts, 'saving' => max(0, $full - $item->price_minor)];
    }

    public function branch(): ?Branch
    {
        return Branch::query()->where('is_default', true)->first() ?? Branch::query()->first();
    }
}
