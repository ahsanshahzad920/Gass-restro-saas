@php
    $format = \App\Support\Money\MoneyFormat::for(tenant());
    $website = app(\App\Support\Website\Website::class);
    $site = $website->site();
    $hours = \App\Support\Website\Hours::state($this->branch());
    $eta = (int) ($website->setting('pickup_minutes', $site) ?? 20);
    $list = $this->listing();
    $favs = $this->favourites();
    $searching = trim($q) !== '';
    $visible = $categories->filter(fn ($c) => $items->has($c->id))->values();
    $keep = array_filter(['table' => $table, 'menu' => $menuKey]);
    $count = (int) array_sum(array_column($cart, 'quantity'));
    $uber = $website->setting('ubereats_url', $site);
    $door = $website->setting('doordash_url', $site);
    // Page hero: Website → Menu page (label, two heading lines, subtitle, image); neutral defaults from the restaurant.
    $cuisine = $website->setting('cuisine', $site);
    $hero = [
        'label' => $website->setting('menu_hero_label', $site) ?? __('Our menu'),
        'line1' => $website->setting('menu_hero_line1', $site) ?? __('Fresh from'),
        'line2' => $website->setting('menu_hero_line2', $site) ?? __(':name’s kitchen', ['name' => tenant()->name]),
        'subtitle' => $website->setting('menu_hero_subtitle', $site) ?? ($cuisine
            ? __(':cuisine dishes, made to order. Pick your favourites and order for pickup or at your table.', ['cuisine' => $cuisine])
            : __('Made to order with fresh ingredients. Pick your favourites and order for pickup or at your table.')),
        'image' => $site->getFirstMediaUrl('menu_hero') ?: $items->flatten()->first(fn ($i) => $i->is_featured && $i->photoUrl())?->photoUrl() ?: $items->flatten()->first(fn ($i) => $i->photoUrl())?->photoUrl(),
    ];
    $sorts = array_filter(['popular' => __('Popularity'), 'price_asc' => __('Price: low to high'), 'price_desc' => __('Price: high to low'), 'rating' => $list['ratings'] ? __('Rating') : null, 'newest' => __('Newest')]);
@endphp
<div class="mp"
     x-data="{ cartOpen: location.hash === '#cart', toast: null, undo: false, timer: null }"
     x-init="$store.cart.hydrate({{ $count }}, {{ $this->total() }}, @js($this->plainQuantities()))"
     x-on:hashchange.window="cartOpen = location.hash === '#cart'"
     x-on:cart-added.window="toast = $event.detail.name; undo = $event.detail.undo; clearTimeout(timer); timer = setTimeout(() => toast = null, 4000)"
     x-on:cart-failed.window="toast = @js(__('Could not add that — please try again.')); undo = false; clearTimeout(timer); timer = setTimeout(() => toast = null, 4000)"
     x-on:menu-paged.window="document.getElementById('menu-items')?.scrollIntoView({ block: 'start' })"
     x-on:keydown.escape.window="cartOpen = false">
    @include('website.partials.test-mode-banner')

    {{-- Page hero --}}
    <section class="mh">
        <div class="mh-copy">
            <span class="mh-label">{{ $hero['label'] }}</span>
            <h1 class="mh-title"><span>{{ $hero['line1'] }}</span> <span class="mh-accent">{{ $hero['line2'] }}</span></h1>
            <p class="mh-sub">{{ $hero['subtitle'] }}</p>
            <p class="mh-facts">
                @if ($hours['label'] !== '')<span @class(['mp-open', 'is-open' => $hours['open']]) role="status"><span class="mp-dot" aria-hidden="true"></span>{{ $hours['label'] }}</span>@endif
                <span class="mp-eta"><x-ui.icon name="clock" class="size-4" />{{ $diningTable ? __('Table :name · served at your table', ['name' => $diningTable->name]) : __('Pickup in ~:n min', ['n' => $eta]) }}</span>
            </p>
            <div class="mh-actions">
                <a href="#menu-items" class="mh-cta">{{ __('Order now') }}<x-ui.icon name="chevron-right" class="size-5 rtl:rotate-180" /></a>
                @unless ($diningTable)
                    @include('website.partials.mode-switch')
                @endunless
            </div>
            @unless ($diningTable)
                <p class="mp-mode-note" x-data x-show="$store.order.mode === 'delivery'" x-cloak>
                    @if ($uber || $door)
                        {{ __('Delivered by our partners:') }} @if ($uber)<a href="{{ $uber }}" target="_blank" rel="noopener">Uber Eats</a>@endif @if ($door)<a href="{{ $door }}" target="_blank" rel="noopener">DoorDash</a>@endif
                    @else
                        {{ __('Delivery is coming soon. Pickup is ready when you are.') }}
                    @endif
                </p>
                <p class="mp-mode-note" x-data x-show="$store.order.mode === 'dinein'" x-cloak>{{ __('At the restaurant? Scan the QR code on your table to order to it.') }}</p>
            @endunless
        </div>
        <div class="mh-art" aria-hidden="true">
            <span class="mh-blob"></span><span class="mh-ring"></span>
            @if ($hero['image'])<img src="{{ $hero['image'] }}" alt="" width="640" height="640" fetchpriority="high">@else<span class="mh-plate"><x-ui.icon name="utensils" class="size-16" /></span>@endif
        </div>
    </section>


    {{-- Category chips: links keep /menu/{category}. --}}
    @if ($visible->count() > 1)
        <nav class="mc-chips" aria-label="{{ __('Menu categories') }}">
            <a href="{{ route('tenant.site.menu', $keep) }}" wire:navigate @class(['mc-chip', 'is-active' => $cat === null]) @if ($cat === null) aria-current="page" @endif><x-ui.icon name="layout-grid" class="size-4" />{{ __('All items') }}</a>
            @foreach ($visible as $c)
                <a href="{{ $c->slug ? route('tenant.online-menu', ['slug' => $c->slug, ...$keep]) : route('tenant.site.menu', $keep) }}" wire:navigate @class(['mc-chip', 'is-active' => $cat === $c->id]) @if ($cat === $c->id) aria-current="page" @endif>
                    @if ($c->photoUrl())<img src="{{ $c->photoUrl() }}" alt="" width="24" height="24" loading="lazy">@endif{{ $c->name }}
                </a>
            @endforeach
        </nav>
    @endif

    {{-- Toolbar: instant search and sort. --}}
    <div class="mt-bar" id="menu-items">
        <label class="mt-search"><span class="sr-only">{{ __('Search the menu') }}</span><x-ui.icon name="search" class="size-5" />
            <input type="search" wire:model.live.debounce.250ms="q" placeholder="{{ __('Search dishes, toppings or more…') }}" autocomplete="off"></label>
        <label class="mt-sort"><span>{{ __('Sort by') }}:</span>
            <select wire:model.live="sort">@foreach ($sorts as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
    </div>
    @if ($searching)<p class="mp-count" role="status">{{ trans_choice(':n dish matches ":q"|:n dishes match ":q"', $list['total'], ['n' => $list['total'], 'q' => trim($q)]) }}</p>@endif

    {{-- Closed: you can still build a basket and pick a time at checkout (order for later). --}}
    @unless ($hours['open'])
        <p class="mp-closed" role="status"><x-ui.icon name="clock" class="size-5" />{{ $hours['label'] !== '' ? $hours['label'] : __('We are closed right now.') }} · {{ $this->canSchedule() ? __('Order now for a later time — choose a slot at checkout.') : __('Browse the menu now and order when we reopen.') }}</p>
    @endunless

    @if ($list['items']->isEmpty())
        <div class="mp-empty"><x-ui.icon name="{{ $searching ? 'search' : 'utensils' }}" class="size-8" />
            <p>{{ $searching ? __('No dishes match ":q".', ['q' => trim($q)]) : ($hours['open'] ? __('Nothing is being served right now. Please ask a member of staff.') : __('We are closed right now. Have a look at our opening hours and come back soon.')) }}</p>
            @if ($searching)<button type="button" class="btn btn-quiet" wire:click="$set('q', '')">{{ __('Show the full menu') }}</button>@endif
        </div>
    @else
        <div class="dc-grid">
            @foreach ($list['items'] as $item)
                <x-site.menu-card :item="$item" :format="$format" :live="true" :closed="! $this->canOrder()" :favourite="in_array($item->id, $favs, true)" />
            @endforeach
        </div>
    @endif

    @if ($list['pages'] > 1)
        <nav class="mpg" aria-label="{{ __('Pages') }}">
            @if ($page > 1)<button type="button" class="mpg-btn" wire:click="goToPage({{ $page - 1 }})" aria-label="{{ __('Previous page') }}"><x-ui.icon name="chevron-left" class="size-5 rtl:rotate-180" /></button>@endif
            @for ($p = 1; $p <= $list['pages']; $p++)
                <button type="button" @class(['mpg-btn', 'is-current' => $p === $page]) wire:click="goToPage({{ $p }})" @if ($p === $page) aria-current="page" @endif aria-label="{{ __('Page :n', ['n' => $p]) }}">{{ $p }}</button>
            @endfor
            @if ($page < $list['pages'])<button type="button" class="mpg-btn" wire:click="goToPage({{ $page + 1 }})" aria-label="{{ __('Next page') }}"><x-ui.icon name="chevron-right" class="size-5 rtl:rotate-180" /></button>@endif
        </nav>
    @endif

    {{-- BUG-01: the cart (pill, drawer and item sheet) lives in a Livewire island, so quick add-to-cart and
         the drawer +/- re-render only this small region instead of the whole menu grid. It is `always`, so a
         full render (search, sort, opening the sheet from a card) keeps it fresh too. --}}
    @island(name: 'cart', always: true)
    @php
        // The island view is compiled on its own, so the page's top-of-file locals aren't in scope here.
        $format = \App\Support\Money\MoneyFormat::for(tenant());
        $count = (int) array_sum(array_column($this->cart, 'quantity'));
    @endphp
    {{-- Floating cart button → cart drawer. Shown/counted from the optimistic store so it reacts instantly;
         the money total follows the server render. --}}
    <button type="button" class="mp-cartbar" x-show="$store.cart.count > 0" x-cloak x-on:click="cartOpen = true">
        <span class="mp-cartbar-count" x-text="$store.cart.count">{{ $count }}</span><span>{{ __('View cart') }}</span><x-money :minor="$this->total()" :format="$format" />
    </button>

    {{-- Cart drawer. The count lives here (inside the island) so the header badge sync stays correct when
         only the cart re-renders. --}}
    <div class="cd-scrim" data-mp-count="{{ $count }}" x-show="cartOpen" x-cloak x-transition.opacity x-on:click="cartOpen = false; history.replaceState(history.state, '', location.pathname + location.search)"></div>
    <aside id="cart" class="cd" x-show="cartOpen" x-cloak x-transition:enter-start="is-off" x-transition:leave-end="is-off" x-trap.noscroll="cartOpen" role="dialog" aria-modal="true" aria-label="{{ __('Your cart') }}">
        {{-- BUG-04: a clear drawer header, the order first, and the "Goes well with" upsell moved below it. --}}
        <div class="cd-head">
            <h2 class="cd-title">{{ __('Your cart') }}@if ($count > 0) <span class="co-count">{{ trans_choice(':n item|:n items', $count, ['n' => $count]) }}</span>@endif</h2>
            <button type="button" class="cd-close" x-on:click="cartOpen = false; history.replaceState(history.state, '', location.pathname + location.search)" aria-label="{{ __('Close cart') }}"><x-ui.icon name="x" class="size-5" /></button>
        </div>
        <div class="cd-body">
            <ul class="co-lines">
                @php $details = app(\App\Support\Website\SiteCart::class)->details($cart) @endphp
                @forelse ($cart as $i => $line)
                    <li class="co-line" wire:key="line-{{ $i }}">
                        <div class="min-w-0">
                            <p class="co-line-name">{{ $line['name'] }}</p>
                            @if (($details[$i] ?? '') !== '')<p class="co-line-sub">{{ $details[$i] }}</p>@endif
                            @if (($line['note'] ?? '') !== '')<p class="co-line-sub">“{{ $line['note'] }}”</p>@endif
                            <div class="cd-line-tools">
                                <div class="mc-stepper is-small" role="group" aria-label="{{ __('Quantity of :item', ['item' => $line['name']]) }}">
                                    <button type="button" wire:click="changeQuantity({{ $i }}, -1)" x-on:click="$store.cart.add({{ $line['item'] }}, -1, {{ $line['unit'] }})" @disabled($line['quantity'] <= 1) aria-label="{{ __('Fewer :item', ['item' => $line['name']]) }}"><x-ui.icon name="minus" class="size-4" /></button>
                                    <span>{{ $line['quantity'] }}</span>
                                    <button type="button" wire:click="changeQuantity({{ $i }}, 1)" x-on:click="$store.cart.add({{ $line['item'] }}, 1, {{ $line['unit'] }})" @disabled($line['quantity'] >= 20) aria-label="{{ __('More :item', ['item' => $line['name']]) }}"><x-ui.icon name="plus" class="size-4" /></button>
                                </div>
                                <button type="button" class="cd-edit" wire:click="editLine({{ $i }})" x-on:click="cartOpen = false" aria-label="{{ __('Edit :item', ['item' => $line['name']]) }}">{{ __('Edit') }}</button>
                                <button type="button" class="cd-remove" wire:click="remove({{ $i }})" aria-label="{{ __('Remove :item', ['item' => $line['name']]) }}"><x-ui.icon name="trash-2" class="size-4" /></button>
                            </div>
                        </div>
                        <x-money :minor="$line['unit'] * $line['quantity']" :format="$format" class="co-line-price" />
                    </li>
                @empty
                    <li class="mp-cart-empty"><x-ui.icon name="shopping-bag" class="size-7" />{{ __('Your order is empty. Add a dish to get started.') }}</li>
                @endforelse
            </ul>
            @if ($cart !== [])
                <dl class="co-totals">
                    <div class="is-total"><dt>{{ __('Subtotal') }}@if ($note = \App\Support\Website\Website::priceNote()) <small>({{ $note }})</small>@endif</dt><dd><x-money :minor="$this->total()" :format="$format" /></dd></div>
                </dl>
                <p class="co-fine">{{ __('Promo codes and pickup time are on the next step.') }}</p>
                <a href="{{ route('tenant.site.checkout', array_filter(['table' => $table])) }}" class="co-place">{{ __('Checkout') }} · <x-money :minor="$this->total()" :format="$format" /></a>
            @endif
            @if (($upsell = $this->upsell())->isNotEmpty())
                <div class="mp-upsell panel">
                    <p class="font-bold">{{ __('Goes well with') }}</p>
                    <ul class="grid gap-2">
                        @foreach ($upsell as $u)
                            <li class="flex items-center justify-between gap-2"><span class="min-w-0 truncate">{{ $u->name }}</span>
                                <button type="button" class="btn btn-quiet min-h-11" wire:click="addQty({{ $u->id }}, 1)" aria-label="{{ __('Add :item', ['item' => $u->name]) }}"><x-ui.icon name="plus" class="size-4" /><x-money :minor="$u->price_minor" :format="$format" /></button></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </aside>

    {{-- Toast after adding, with Undo. --}}
    <div class="mp-toast" role="status" aria-live="polite" x-show="toast" x-cloak x-transition.opacity>
        <x-ui.icon name="check" class="size-4" /><span x-text="toast ? @js(__('Added')).concat(' ', toast) : ''"></span>
        <button type="button" x-show="undo" x-on:click="$wire.undo(); toast = null" class="mp-toast-undo">{{ __('Undo') }}</button>
    </div>

    {{-- Item sheet: modal on desktop, bottom sheet on phones. --}}
    @if ($editing = $this->editing())
        @php
            $editing->loadMissing(['dietaryTags', 'allergens']);
            $variations = $editing->variations->where('is_active', true);
            $sheetBadges = \App\Support\Website\ItemBadges::for($editing);
        @endphp
        <div class="ms-backdrop" wire:click="$set('editingItem', null)"></div>
        <div class="ms" role="dialog" aria-modal="true" aria-labelledby="ms-title" x-data x-trap.noscroll="true" x-on:keydown.escape.window="$wire.set('editingItem', null)" wire:key="sheet-{{ $editing->id }}">
            <form wire:submit="confirmItem" class="ms-inner">
                <button type="button" class="ms-close" wire:click="$set('editingItem', null)" aria-label="{{ __('Close') }}"><x-ui.icon name="x" class="size-5" /></button>
                @if ($editing->photoUrl())
                    <div class="ms-photo"><img src="{{ $editing->photoUrl() }}" alt="{{ $editing->name }}" width="640" height="480"></div>
                @endif
                <div class="ms-body">
                    <h2 id="ms-title" class="ms-title">{{ $editing->name }}</h2>
                    <p class="ms-price"><x-money :minor="$editing->price_minor" :format="$format" /></p>
                    @if ($editing->description)<p class="ms-desc">{{ $editing->description }}</p>@endif
                    @if ($sheetBadges !== [])
                        <ul class="mc-badges">@foreach ($sheetBadges as $b)<li class="mc-badge mc-badge-{{ $b['key'] }}"><x-ui.icon :name="$b['icon']" class="size-3.5" />{{ $b['label'] }}</li>@endforeach</ul>
                    @endif
                    @if ($editing->allergens->isNotEmpty() || $editing->contains_note)
                        <p class="ms-allergens"><strong>{{ __('Allergens') }}:</strong> {{ $editing->allergens->pluck('name')->implode(', ') }}@if ($editing->contains_note) {{ $editing->contains_note }}@endif</p>
                    @endif

                    @if ($variations->isNotEmpty())
                        <fieldset class="ms-group">
                            <legend><span>{{ __('Size') }}</span><span class="ms-req">{{ __('Required') }}</span></legend>
                            @foreach ($variations as $variation)
                                <label class="ms-option"><input type="radio" wire:model.live="editingVariation" value="{{ $variation->id }}"><span>{{ $variation->name }}</span><x-money :minor="$variation->price_minor" :format="$format" /></label>
                            @endforeach
                        </fieldset>
                    @endif
                    @foreach ($editing->addonGroups as $group)
                        <fieldset class="ms-group">
                            <legend><span>{{ $group->name }}</span>
                                <span class="ms-req">{{ $group->min_select > 0 ? ($group->min_select === $group->max_select ? __('Choose :n', ['n' => $group->min_select]) : __('Choose :min to :max', ['min' => $group->min_select, 'max' => $group->max_select])) : ($group->max_select > 0 ? __('Optional · up to :n', ['n' => $group->max_select]) : __('Optional')) }}</span></legend>
                            @foreach ($group->addons->where('is_active', true) as $addon)
                                <label class="ms-option"><input type="checkbox" wire:model.live="editingAddons.{{ $addon->id }}"><span>{{ $addon->name }}</span>@if ($addon->price_minor)<span>+<x-money :minor="$addon->price_minor" :format="$format" /></span>@endif</label>
                            @endforeach
                        </fieldset>
                    @endforeach
                    @error('editingAddons')<p role="alert" class="ms-error">{{ $message }}</p>@enderror
                    <label class="ms-group grid gap-1"><span class="font-semibold">{{ __('Special instructions') }}</span>
                        <textarea wire:model="editingNote" class="input" rows="2" maxlength="140" placeholder="{{ __('e.g. no onions, sauce on the side') }}"></textarea></label>
                    @error('editingNote')<p role="alert" class="ms-error">{{ $message }}</p>@enderror
                </div>
                <div class="ms-foot">
                    <div class="mc-stepper" role="group" aria-label="{{ __('Quantity') }}">
                        <button type="button" wire:click="$set('editingQty', {{ max(1, $editingQty - 1) }})" @disabled($editingQty <= 1) aria-label="{{ __('One fewer') }}"><x-ui.icon name="minus" class="size-4" /></button>
                        <span aria-live="polite">{{ $editingQty }}</span>
                        <button type="button" wire:click="$set('editingQty', {{ min(20, $editingQty + 1) }})" @disabled($editingQty >= 20) aria-label="{{ __('One more') }}"><x-ui.icon name="plus" class="size-4" /></button>
                    </div>
                    <button type="submit" class="btn btn-primary ms-add" wire:loading.attr="disabled" wire:target="confirmItem">
                        {{ $editingLine !== null ? __('Update · :n', ['n' => $editingQty]) : __('Add :n to order', ['n' => $editingQty]) }} · <x-money :minor="$this->editingTotal()" :format="$format" />
                    </button>
                </div>
            </form>
        </div>
    @endif
    @endisland
</div>
