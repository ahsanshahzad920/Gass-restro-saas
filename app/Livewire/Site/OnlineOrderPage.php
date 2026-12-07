<?php

declare(strict_types=1);

namespace App\Livewire\Site;

use App\Actions\Orders\PlaceOrder;
use App\Enums\DiningTableStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderType;
use App\Enums\PreferenceSource;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerPreference;
use App\Models\DiningTable;
use App\Models\Membership;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\OnlineMenu;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Growth\GiftCards;
use App\Support\Growth\Pricing;
use App\Support\Modules\TenantModules;
use App\Support\Notifications\NotificationHub;
use App\Support\Website\SiteCart;
use App\Support\Website\Website;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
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

    /** US checkout: optional tip as a percentage of the order. */
    public int $tipPercent = 0;

    public function tip(): int
    {
        return app(Website::class)->tipsOn() ? intdiv($this->total() * max(0, min(30, $this->tipPercent)), 100) : 0;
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

    public string $name = '';

    public string $phone = '';

    public string $notes = '';

    public string $code = '';

    public ?string $placed = null;

    public function diningTable(): ?DiningTable
    {
        return $this->table === null ? null : DiningTable::query()->with('branch')->where('qr_token', $this->table)->where('is_active', true)->first();
    }

    public function branch(): Branch
    {
        return $this->diningTable()->branch ?? Branch::query()->where('is_default', true)->firstOrFail();
    }

    /** @return Collection<int, MenuCategory> */
    public function categories(): Collection
    {
        $only = $this->onlineMenu()?->menu_id;

        return Menu::openAt($this->branch(), 'online')->when($only !== null, fn ($menus) => $menus->where('id', $only))
            ->flatMap(fn (Menu $m) => $m->categories)->unique('id')->where('is_active', true)->values();
    }

    /** @return Collection<int|string, \Illuminate\Database\Eloquent\Collection<int, MenuItem>> */
    public function items(): Collection
    {
        $branch = $this->branch();

        // The whole menu is on one page; /menu/{category} scrolls to that category (scroll-spy chips).
        return MenuItem::query()->with(['addonGroups.addons', 'variations', 'branches', 'dietaryTags', 'allergens', 'media', 'menuCategory.media'])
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

        abort_if((bool) $item->sold_out_until?->isFuture(), 422, __('This item is not available right now.'));

        if ($item->addonGroups->isNotEmpty() || $item->variations->where('is_active', true)->isNotEmpty()) {
            $this->open($item->id);

            return;
        }

        $this->push($item, null, []);
        $this->justAdded = $item->id;
        $this->dispatch('cart-added', name: $item->name, item: $item->id, undo: false);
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
        $addons = array_map(fn () => 1, array_filter($this->editingAddons));

        foreach ($item->addonGroups as $group) {
            $count = count(array_intersect_key($addons, array_flip($group->addons->modelKeys())));
            if ($count < $group->min_select || $count > $group->max_select) {
                throw ValidationException::withMessages(['editingAddons' => __('Choose :min to :max for :group.', ['min' => $group->min_select, 'max' => $group->max_select, 'group' => $group->name])]);
            }
        }

        $this->validate(['editingNote' => ['nullable', 'string', 'max:140'], 'editingQty' => ['integer', 'min:1', 'max:20']]);
        $this->push($item, $this->editingVariation, $addons, $this->editingQty, trim($this->editingNote));
        $this->editingItem = null;
        $this->justAdded = $item->id;
        $this->dispatch('cart-added', name: $item->name, item: $item->id, undo: false);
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
    }

    public function remove(int $index): void
    {
        unset($this->cart[$index]);
        $this->cart = array_values($this->cart);
    }

    public function total(): int
    {
        return array_sum(array_map(fn ($l) => $l['unit'] * $l['quantity'], $this->cart));
    }

    /**
     * Hook for vouchers and discounts (Customers & Growth).
     *
     * @return list<array<string, mixed>>
     */
    public function discounts(): array
    {
        if (! $this->growthOn() || $this->cart === []) {
            return [];
        }

        // A gift card code pays for the order after it is placed; any other code is a voucher.
        $code = trim($this->code);
        $voucher = $code !== '' && ! app(Pricing::class)->isGiftCard($code) ? $code : null;

        return app(Pricing::class)->discounts($this->branch(), $this->diningTable() ? OrderType::DineIn : OrderType::Pickup, $this->basket(), $this->customer(), $voucher);
    }

    private function growthOn(): bool
    {
        $tenant = tenant();

        return $tenant instanceof Tenant && app(TenantModules::class)->enabled($tenant, 'growth');
    }

    /** @return list<array{menu_item_id: int, quantity: int, unit: int}> */
    private function basket(): array
    {
        return array_map(fn ($l) => ['menu_item_id' => $l['item'], 'quantity' => $l['quantity'], 'unit' => $l['unit']], $this->cart);
    }

    public function customer(): ?Customer
    {
        $customer = auth('customer')->user();

        return $customer instanceof Customer ? $customer : null;
    }

    public function place(): void
    {
        $table = $this->diningTable();
        $this->validate(['name' => [$table ? 'nullable' : 'required', 'string', 'max:80'], 'phone' => ['nullable', 'string', 'max:32'], 'notes' => ['nullable', 'string', 'max:200']]);

        $key = 'online-order:'.tenant()?->getTenantKey().':'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw ValidationException::withMessages(['cart' => __('Too many orders from this device. Please ask a member of staff.')]);
        }
        RateLimiter::hit($key, 600);

        $order = app(PlaceOrder::class)->handle($this->branch(), $table ? OrderType::DineIn : OrderType::Pickup, $table ? OrderChannel::TableQr : OrderChannel::Website,
            array_map(fn ($l) => ['menu_item_id' => $l['item'], 'variation_id' => $l['variation'], 'quantity' => $l['quantity'], 'addons' => $l['addons'], 'notes' => ($l['note'] ?? '') !== '' ? $l['note'] : null], $this->cart),
            [
                'table_id' => $table?->id, 'customer_name' => $this->name ?: null, 'customer_phone' => $this->phone ?: null, 'notes' => $this->notes ?: null,
                'discounts' => $this->discounts(), 'tip_minor' => $this->tip(), 'idempotency_key' => 'web-'.Str::uuid()->toString(), 'customer_id' => $this->customer()?->id,
            ]);

        if ($table !== null) {
            $table->forceFill(['status' => DiningTableStatus::Occupied])->save();
        }

        if ($this->growthOn() && trim($this->code) !== '' && app(Pricing::class)->isGiftCard($this->code)) {
            app(GiftCards::class)->pay($this->code, $order);
        }

        $this->notifyStaff($order);
        // "Order your usual again" on the fast-food theme: item ids and quantities only, for 90 days.
        Cookie::queue('site_usual', (string) json_encode(array_map(fn ($l) => [$l['item'], $l['quantity']], array_slice($this->cart, 0, 10))), 60 * 24 * 90);
        $this->placed = $order->reference;
        $this->cart = [];
    }

    private function notifyStaff(Order $order): void
    {
        $users = User::query()->whereIn('id', Membership::query()->where('status', 'active')->select('user_id'))->get()
            ->filter(fn ($u) => $u->can('orders.viewAny'));
        app(NotificationHub::class)->send($users, 'orders.new_online', __('New order #:n', ['n' => $order->daily_number]),
            $order->table_name ? __('Table :name ordered online.', ['name' => $order->table_name]) : __(':name ordered for pickup.', ['name' => $order->customer_name]));
    }

    public function placedOrder(): ?Order
    {
        return $this->placed === null ? null : Order::query()->where('reference', $this->placed)->first();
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
