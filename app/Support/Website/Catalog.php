<?php

declare(strict_types=1);

namespace App\Support\Website;

use App\Filament\Restaurant\Concerns\Money;
use App\Models\Branch;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\OnlineMenu;
use Illuminate\Support\Collection;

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

    private ?string $menuSlug = null;

    /** @return Collection<int, MenuCategory> */
    public function categories(): Collection
    {
        return $this->categories ??= MenuCategory::query()->with('media')->where('is_active', true)->orderBy('sort')->orderBy('id')->get()
            ->filter(fn (MenuCategory $c): bool => $this->items()->contains('menu_category_id', $c->id))->values();
    }

    /** @return Collection<int, MenuItem> */
    public function items(): Collection
    {
        return $this->items ??= MenuItem::query()->with(['media', 'addonGroups.addons', 'variations', 'dietaryTags'])->withAvg(['reviews' => fn ($query) => $query->where('status', 'approved')], 'rating')
            ->where('is_active', true)->whereHas('menuCategory', fn ($query) => $query->where('is_active', true))
            ->orderBy('sort')->orderBy('id')->limit(300)->get();
    }

    /** @return Collection<int, MenuItem> */
    public function featured(int $limit = 8): Collection
    {
        $featured = $this->items()->where('is_featured', true);

        return ($featured->isEmpty() ? $this->items() : $featured)->take($limit)->values();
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
        $menu = $this->menuSlug ??= (string) OnlineMenu::query()->where('is_default', true)->where('is_active', true)->value('slug');

        return $menu !== '' ? route('tenant.online-menu', ['slug' => $menu, 'add' => $item->id]) : route('tenant.order', ['add' => $item->id]);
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

    public function branch(): ?Branch
    {
        return Branch::query()->where('is_default', true)->first() ?? Branch::query()->first();
    }
}
