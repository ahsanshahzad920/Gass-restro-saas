<?php

declare(strict_types=1);

namespace App\Livewire\Site;

use App\Enums\PreferenceSource;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerPreference;
use App\Models\DiningTable;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\OnlineMenu;
use App\Models\Order;
use App\Support\Settings\TenantSettings;
use App\Support\Website\Hours;
use App\Support\Website\SiteCart;
use App\Support\Website\Website;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The online menu and ordering. From a table QR code it knows the table: the order goes straight
 * to the kitchen screen and is paid at the counter. Without a table it is a pickup order.
 */
#[Layout('components.layouts.site')]
class OnlineOrderPage extends Component
{
    #[Url]
    public ?string $table = null;

    /** Website search and category filter. */
    #[Url(except: '')]
    public string $q = '';

    /** Sort: popular, price_asc, price_desc, rating (only when reviews exist), newest. */
    #[Url(except: 'popular')]
    public string $sort = 'popular';

    /** "All items" is paged, 12 at a time; a category shows all of its dishes. */
    #[Url(except: 1)]
    public int $page = 1;

    public const int PER_PAGE = 12;

    /** @var array{0: int, 1: int}|null The last "Add to cart", so the toast can undo it: [line index, quantity]. */
    public ?array $lastAdd = null;

    /** Category filter, from the path: /menu/{category-slug}. */
    public ?int $cat = null;

    /** "Add to cart" from the website: opens this item's options (or adds it) on arrival. */
    #[Url(as: 'add')]
    public ?int $addItemId = null;

    /** A non-default online menu (?menu=late-night); without it the default online menu is shown. */
    #[Url(as: 'menu')]
    public ?string $menuKey = null;

    public function mount(?string $slug = null): void
    {
        // The cart lives in the session, shared with the website (one-tap add, build your own, concierge).
        $this->cart = app(SiteCart::class)->lines();
        $keep = array_filter(request()->only(['table', 'add', 'q', 'menu']), fn ($v): bool => is_string($v) && $v !== '');

        // Old link: ?cat=5 → /menu/{category}.
        if ($slug === null && request()->integer('cat') > 0) {
            $category = MenuCategory::query()->whereKey(request()->integer('cat'))->value('slug');
            $this->permanentRedirect($category !== null ? route('tenant.online-menu', ['slug' => $category, ...$keep]) : route('tenant.site.menu', $keep));
        }

        if ($slug !== null) {
            $category = MenuCategory::query()->where('slug', $slug)->where('is_active', true)->first();
            if ($category !== null) {
                $this->cat = $category->id;
            } else {
                // Old link: /menu/{online-menu} → /menu (default) or /menu?menu={slug}.
                $menu = OnlineMenu::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();
                $this->permanentRedirect(route('tenant.site.menu', [...$keep, 'menu' => $menu->is_default ? null : $menu->slug]));
            }
        }

        abort_if($this->menuKey !== null && ! OnlineMenu::query()->where('slug', $this->menuKey)->where('is_active', true)->exists(), 404);

        if ($this->addItemId !== null) {
            $id = $this->addItemId;
            $this->addItemId = null;
            if (MenuItem::query()->whereKey($id)->whereIn('menu_category_id', $this->categories()->pluck('id'))->exists()) {
                // ?add= and /item/{slug}: open the dish's sheet (photo, options, note, quantity).
                $this->open($id);
            }
        }
    }

    /** The website header shows how many items are in the cart. */
    public function dehydrate(): void
    {
        app(SiteCart::class)->put($this->cart);
    }

    /**
     * Authoritative cart totals for the optimistic Alpine store to reconcile against (BUG-01). Dispatched
     * from the actions themselves — an island-scoped cart action skips render()/dehydrate() collection.
     */
    private function syncCart(): void
    {
        $this->dispatch('cart-synced',
            count: (int) array_sum(array_column($this->cart, 'quantity')),
            total: $this->total(),
            lines: $this->plainQuantities(),
        );
    }

    public function onlineMenu(): ?OnlineMenu
    {
        $menus = OnlineMenu::query()->where('is_active', true);

        return $this->menuKey === null ? $menus->where('is_default', true)->first() : $menus->where('slug', $this->menuKey)->first();
    }

    private function permanentRedirect(string $url): never
    {
        throw new HttpResponseException(redirect($url, 301));
    }

    /** @var list<array{item: int, name: string, variation: ?int, addons: array<int, int>, quantity: int, unit: int, note?: string}> */
    public array $cart = [];

    public ?int $editingItem = null;

    public ?int $editingVariation = null;

    /** @var array<int, bool> */
    public array $editingAddons = [];

    /** Item sheet: how many, and a note for the kitchen ("no onions"). */
    public int $editingQty = 1;

    public string $editingNote = '';

    /** The item just added: drives the "Goes well with" suggestions. */
    public ?int $justAdded = null;

    /** The cart line being edited in the sheet (null: a new add). */
    public ?int $editingLine = null;

    // Per-request memos (protected: Livewire does not serialise these, so they reset each request).
    // Without them branch()/testMode()/canOrder() and the menu queries ran dozens of times per render
    // (once per card), which dominated the island update's server time.
    protected bool $tableResolved = false;

    protected ?DiningTable $tableMemo = null;

    protected ?Branch $branchMemo = null;

    protected ?bool $testModeMemo = null;

    protected ?bool $orderingOpenMemo = null;

    protected ?bool $canScheduleMemo = null;

    protected ?Collection $categoriesMemo = null;

    protected ?Collection $itemsMemo = null;

    public function diningTable(): ?DiningTable
    {
        if (! $this->tableResolved) {
            $this->tableMemo = $this->table === null ? null : DiningTable::query()->with('branch')->where('qr_token', $this->table)->where('is_active', true)->first();
            $this->tableResolved = true;
        }

        return $this->tableMemo;
    }

    public function branch(): Branch
    {
        return $this->branchMemo ??= $this->diningTable()->branch ?? Branch::query()->where('is_default', true)->firstOrFail();
    }

    /** @return Collection<int, MenuCategory> */
    public function categories(): Collection
    {
        if ($this->categoriesMemo !== null) {
            return $this->categoriesMemo;
        }
        $only = $this->onlineMenu()?->menu_id;

        // The full menu is always browsable (even when closed); ordering is gated by orderingOpen().
        return $this->categoriesMemo = Menu::forChannel($this->branch(), 'online')->when($only !== null, fn ($menus) => $menus->where('id', $only))
            ->flatMap(fn (Menu $m) => $m->categories)->unique('id')->where('is_active', true)->values();
    }

    /**
     * Whether the restaurant is open to take an order right now (drives the closed banner and add-to-cart).
     * Uses Hours::openNow so a branch with no opening hours set counts as always open, matching checkout.
     */
    public function orderingOpen(): bool
    {
        return $this->orderingOpenMemo ??= (Hours::openNow($this->branch()) || $this->testMode());
    }

    /**
     * Closed now, but there is a later opening to order for: the customer can still fill a basket and pick
     * a time at checkout (the slot picker there only offers times within opening hours). Pre-orders are off
     * only when there are no opening hours at all (then orderingOpen() is already true) — so this is simply
     * "closed, with hours set".
     */
    public function canSchedule(): bool
    {
        if ($this->canScheduleMemo !== null) {
            return $this->canScheduleMemo;
        }

        // Honour the "Take scheduled orders while closed" setting: when off, a closed branch shows its
        // next opening time instead of letting guests pre-order. Staff test mode still bypasses it.
        if (! $this->testMode() && ! (bool) app(TenantSettings::class)->get('ordering.scheduled_when_closed', $this->branch())) {
            return $this->canScheduleMemo = false;
        }

        return $this->canScheduleMemo = ! $this->orderingOpen() && Hours::state($this->branch())['week']->isNotEmpty();
    }

    /** May the customer add to the basket at all — now, or for a later slot. */
    public function canOrder(): bool
    {
        return $this->orderingOpen() || $this->canSchedule();
    }

    /** QA test mode: a super admin or the restaurant's own staff may order while it is closed. */
    public function testMode(): bool
    {
        return $this->testModeMemo ??= app(\App\Support\Website\Website::class)->testMode($this->branch());
    }

    /** @return Collection<int|string, \Illuminate\Database\Eloquent\Collection<int, MenuItem>> */
    public function items(): Collection
    {
        if ($this->itemsMemo !== null) {
            return $this->itemsMemo;
        }
        $branch = $this->branch();

        // The whole menu is on one page; /menu/{category} scrolls to that category (scroll-spy chips).
        return $this->itemsMemo = MenuItem::query()->with(['addonGroups.addons', 'variations', 'branches', 'dietaryTags', 'allergens', 'media', 'menuCategory.media'])
            ->withAvg(['reviews' => fn ($r) => $r->where('status', 'approved')], 'rating')
            ->withCount(['reviews' => fn ($r) => $r->where('status', 'approved'), 'orderItems'])
            ->whereIn('menu_category_id', $this->categories()->pluck('id'))->where('is_active', true)
            ->when(trim($this->q) !== '', fn ($query) => $query->where('search_name', 'like', '%'.mb_strtolower(trim($this->q)).'%'))
            ->orderBy('sort')->get()
            ->filter(fn (MenuItem $i) => $i->branches->isEmpty() || $i->branches->contains('id', $branch->id))
            ->groupBy('menu_category_id')->toBase();
    }

    public function add(int $itemId): void
    {
        $item = MenuItem::query()->with(['addonGroups', 'variations'])->whereIn('menu_category_id', $this->categories()->pluck('id'))->findOrFail($itemId);

        abort_unless($this->canOrder(), 422, __('Ordering is not available right now.'));
        abort_if((bool) $item->sold_out_until?->isFuture(), 422, __('This item is not available right now.'));

        if ($item->addonGroups->isNotEmpty() || $item->variations->where('is_active', true)->isNotEmpty()) {
            $this->open($item->id);

            return;
        }

        $this->push($item, null, []);
        $this->justAdded = $item->id;
        $this->dispatch('cart-added', name: $item->name, item: $item->id, undo: false);
        $this->syncCart();
    }

    /** Opens the item sheet (photo, options, note, quantity) for any dish. */
    public function open(int $itemId): void
    {
        $item = MenuItem::query()->with('variations')->whereIn('menu_category_id', $this->categories()->pluck('id'))->findOrFail($itemId);
        $this->editingItem = $item->id;
        $active = $item->variations->where('is_active', true);
        $this->editingVariation = ($active->firstWhere('is_default', true) ?? $active->first())?->id;
        $this->editingAddons = [];
        $this->editingQty = 1;
        $this->editingNote = '';
        $this->editingLine = null;
    }

    /** The cart line's "Edit": the sheet opens with that line's size, options, note and quantity; saving replaces the line. */
    public function editLine(int $index): void
    {
        $line = $this->cart[$index] ?? null;
        if ($line === null) {
            return;
        }
        $this->open((int) $line['item']);
        $this->editingVariation = $line['variation'];
        $this->editingAddons = array_map(fn () => true, (array) $line['addons']);
        $this->editingQty = (int) $line['quantity'];
        $this->editingNote = (string) ($line['note'] ?? '');
        $this->editingLine = $index;
    }

    /** The card's "−" for a dish without options: one fewer of its plain line. */
    public function decrement(int $itemId): void
    {
        foreach (array_reverse(array_keys($this->cart), true) as $i) {
            $l = $this->cart[$i];
            if ($l['item'] === $itemId && $l['variation'] === null && $l['addons'] === [] && ($l['note'] ?? '') === '') {
                $this->changeQuantity($i, -1);

                return;
            }
        }
    }

    /** @return array<int, int> item id => quantity of its plain lines (the card stepper) */
    public function plainQuantities(): array
    {
        $out = [];
        foreach ($this->cart as $l) {
            if ($l['variation'] === null && $l['addons'] === [] && ($l['note'] ?? '') === '') {
                $out[$l['item']] = ($out[$l['item']] ?? 0) + $l['quantity'];
            }
        }

        return $out;
    }

    /** Live price on the sheet's button: (size or base price + chosen add-ons) × quantity. */
    public function editingTotal(): int
    {
        $item = $this->editing();
        if ($item === null) {
            return 0;
        }
        $unit = $this->editingVariation ? (int) $item->variations->firstWhere('id', $this->editingVariation)?->price_minor : $item->price_minor;
        $unit += (int) $item->addonGroups->flatMap->addons->whereIn('id', array_keys(array_filter($this->editingAddons)))->sum('price_minor');

        return $unit * max(1, min(20, $this->editingQty));
    }

    /**
     * "Goes well with": up to 3 dishes from other categories, featured first, not already in the cart.
     *
     * @return Collection<int, MenuItem>
     */
    public function upsell(): Collection
    {
        $added = $this->justAdded === null ? null : MenuItem::query()->find($this->justAdded);
        if ($added === null) {
            return collect();
        }
        $inCart = array_column($this->cart, 'item');

        return $this->items()->flatten()->reject(fn (MenuItem $i): bool => $i->menu_category_id === $added->menu_category_id || in_array($i->id, $inCart, true) || (bool) $i->sold_out_until?->isFuture())
            ->sortByDesc('is_featured')->take(3)->values();
    }

    public function editing(): ?MenuItem
    {
        return $this->editingItem === null ? null : MenuItem::query()->with(['addonGroups.addons', 'variations'])->find($this->editingItem);
    }

    public function confirmItem(): void
    {
        $item = $this->editing() ?? abort(404);
        abort_unless($this->canOrder(), 422, __('Ordering is not available right now.'));
        $addons = array_map(fn () => 1, array_filter($this->editingAddons));

        foreach ($item->addonGroups as $group) {
            $count = count(array_intersect_key($addons, array_flip($group->addons->modelKeys())));
            if ($count < $group->min_select || $count > $group->max_select) {
                throw ValidationException::withMessages(['editingAddons' => __('Choose :min to :max for :group.', ['min' => $group->min_select, 'max' => $group->max_select, 'group' => $group->name])]);
            }
        }

        $this->validate(['editingNote' => ['nullable', 'string', 'max:140'], 'editingQty' => ['integer', 'min:1', 'max:20']]);
        if ($this->editingLine !== null && isset($this->cart[$this->editingLine])) {
            // Editing a cart line: the old line goes, the new choice merges like any add.
            $this->remove($this->editingLine);
        }
        $this->editingLine = null;
        $this->push($item, $this->editingVariation, $addons, $this->editingQty, trim($this->editingNote));
        $this->editingItem = null;
        $this->justAdded = $item->id;
        $this->dispatch('cart-added', name: $item->name, item: $item->id, undo: false);
        $this->syncCart();
    }

    /**
     * Same dish, same choices and note: the line goes up in quantity instead of a second "1 ×" row.
     *
     * @param  array<int, int>  $addons
     */
    private function push(MenuItem $item, ?int $variation, array $addons, int $quantity = 1, string $note = ''): void
    {
        ksort($addons);
        foreach ($this->cart as $i => $line) {
            $lineAddons = $line['addons'];
            ksort($lineAddons);
            if ($line['item'] === $item->id && $line['variation'] === $variation && $lineAddons === $addons && ($line['note'] ?? '') === $note) {
                $this->cart[$i]['quantity'] = min(20, $line['quantity'] + $quantity);

                return;
            }
        }

        $unit = $variation ? (int) $item->variations->firstWhere('id', $variation)?->price_minor : $item->price_minor;
        $unit += (int) $item->addonGroups->flatMap->addons->whereIn('id', array_keys($addons))->sum('price_minor');
        $this->cart[] = ['item' => $item->id, 'name' => $item->name, 'variation' => $variation, 'addons' => $addons, 'quantity' => max(1, min(20, $quantity)), 'unit' => $unit, 'note' => $note];
    }

    /** Cart quantity +/- (1 to 20); going below 1 removes the line. */
    public function changeQuantity(int $index, int $delta): void
    {
        if (! isset($this->cart[$index])) {
            return;
        }
        $quantity = $this->cart[$index]['quantity'] + ($delta < 0 ? -1 : 1);
        if ($quantity < 1) {
            $this->remove($index);

            return;
        }
        $this->cart[$index]['quantity'] = min(20, $quantity);
        $this->syncCart();
    }

    public function remove(int $index): void
    {
        unset($this->cart[$index]);
        $this->cart = array_values($this->cart);
        $this->syncCart();
    }

    public function total(): int
    {
        return array_sum(array_map(fn ($l) => $l['unit'] * $l['quantity'], $this->cart));
    }

    public function customer(): ?Customer
    {
        $customer = auth('customer')->user();

        return $customer instanceof Customer ? $customer : null;
    }

    /**
     * The dishes on screen: one category (all of it) or all items (sorted, 12 per page), after search.
     *
     * @return array{items: Collection<int, MenuItem>, total: int, pages: int, ratings: bool}
     */
    public function listing(): array
    {
        $all = $this->items()->flatten(1)->values();
        if ($this->cat !== null) {
            $all = $all->where('menu_category_id', $this->cat)->values();
        }
        $ratings = $all->contains(fn (MenuItem $i): bool => (int) ($i->reviews_count ?? 0) > 0);
        $sort = $this->sort === 'rating' && ! $ratings ? 'popular' : $this->sort;
        $sorted = (match ($sort) {
            'price_asc' => $all->sortBy('price_minor'),
            'price_desc' => $all->sortByDesc('price_minor'),
            'rating' => $all->sortByDesc(fn (MenuItem $i): float => (float) ($i->reviews_avg_rating ?? 0)),
            'newest' => $all->sortByDesc('created_at'),
            default => $all->sortBy([fn (MenuItem $a, MenuItem $b): int => (int) $b->is_featured <=> (int) $a->is_featured, fn (MenuItem $a, MenuItem $b): int => (int) ($b->order_items_count ?? 0) <=> (int) ($a->order_items_count ?? 0)]),
        })->values();

        $total = $sorted->count();
        if ($this->cat !== null) {
            return ['items' => $sorted, 'total' => $total, 'pages' => 1, 'ratings' => $ratings];
        }
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $this->page = max(1, min($this->page, $pages));

        return ['items' => $sorted->forPage($this->page, self::PER_PAGE)->values(), 'total' => $total, 'pages' => $pages, 'ratings' => $ratings];
    }

    public function updatedQ(): void
    {
        $this->page = 1;
    }

    public function updatedSort(): void
    {
        $this->page = 1;
    }

    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
        $this->dispatch('menu-paged');
    }

    /** The card's "Add to cart" with its own quantity (dishes with required options open the sheet instead). */
    public function addQty(int $itemId, int $quantity = 1): void
    {
        $item = MenuItem::query()->with(['addonGroups', 'variations'])->whereIn('menu_category_id', $this->categories()->pluck('id'))->findOrFail($itemId);
        abort_unless($this->canOrder(), 422, __('Ordering is not available right now.'));
        abort_if((bool) $item->sold_out_until?->isFuture(), 422, __('This item is not available right now.'));
        if (app(SiteCart::class)->needsChoice($item)) {
            $this->open($item->id);

            return;
        }

        $quantity = max(1, min(20, $quantity));
        $this->push($item, null, [], $quantity);
        $index = collect($this->cart)->search(fn (array $l): bool => $l['item'] === $item->id && $l['variation'] === null && $l['addons'] === [] && ($l['note'] ?? '') === '');
        $this->lastAdd = is_int($index) ? [$index, $quantity] : null;
        $this->justAdded = $item->id;
        $this->dispatch('cart-added', name: $item->name, item: $item->id, undo: true);
        $this->syncCart();
    }

    /** "Undo" in the toast: takes back the last "Add to cart". */
    public function undo(): void
    {
        [$index, $quantity] = $this->lastAdd ?? [null, 0];
        if ($index !== null && isset($this->cart[$index])) {
            $left = $this->cart[$index]['quantity'] - $quantity;
            $left > 0 ? $this->cart[$index]['quantity'] = $left : $this->remove($index);
        }
        $this->lastAdd = null;
        $this->justAdded = null;
        $this->syncCart();
    }

    /** @return list<int> the signed-in customer's favourite dishes */
    public function favourites(): array
    {
        $customer = $this->customer();

        return $customer === null ? [] : CustomerPreference::query()->where('customer_id', $customer->id)->where('key', 'favourite_item')
            ->pluck('value')->map(fn ($v): int => (int) (is_array($v) ? ($v['item_id'] ?? 0) : $v))->filter()->values()->all();
    }

    /** The heart: saves a favourite for signed-in customers; guests are asked to sign in first. */
    public function toggleFavourite(int $itemId): void
    {
        $customer = $this->customer();
        if ($customer === null) {
            session()->put('url.intended', route('tenant.site.menu'));
            $this->redirect(route('tenant.login'));

            return;
        }

        $existing = CustomerPreference::query()->where('customer_id', $customer->id)->where('key', 'favourite_item')->get()
            ->first(fn (CustomerPreference $p): bool => (int) (is_array($p->value) ? ($p->value['item_id'] ?? 0) : $p->value) === $itemId);
        $existing !== null
            ? $existing->delete()
            : CustomerPreference::query()->create(['customer_id' => $customer->id, 'key' => 'favourite_item', 'value' => ['item_id' => $itemId], 'source' => PreferenceSource::Stated, 'confidence' => 1, 'confirmed_at' => now()]);
    }

    public function render(): View
    {
        $categories = $this->categories();
        $items = $this->items();
        $category = $this->cat !== null ? $categories->firstWhere('id', $this->cat) : null;
        $name = (string) tenant()?->getAttribute('name');
        $dishes = $items->flatten()->take(4)->map(fn (MenuItem $i): string => (string) $i->name)->implode(', ');

        // Each menu page has its own title, description and self-referencing canonical (no query string).
        return view('livewire.site.online-order-page', ['diningTable' => $this->diningTable(), 'categories' => $categories, 'items' => $items])
            ->layoutData([
                'fullTitle' => $category !== null ? __(':category | :name menu', ['category' => $category->name, 'name' => $name]) : __('Menu | :name', ['name' => $name]),
                'description' => $category !== null
                    ? __(':category at :name: :dishes. Order online for pickup or at your table.', ['category' => $category->name, 'name' => $name, 'dishes' => $dishes])
                    : __('The full menu of :name: :dishes. Order online for pickup or at your table.', ['name' => $name, 'dishes' => $dishes]),
                'canonical' => $category?->slug ? route('tenant.online-menu', $category->slug) : route('tenant.site.menu'),
            ]);
    }
}
