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
<div class="mp" data-mp-count="{{ $count }}"
     x-data="{ cartOpen: location.hash === '#cart', toast: null, undo: false, timer: null }"
     x-on:hashchange.window="cartOpen = location.hash === '#cart'"
     x-on:cart-added.window="toast = $event.detail.name; undo = $event.detail.undo; clearTimeout(timer); timer = setTimeout(() => toast = null, 4000)"
     x-on:menu-paged.window="document.getElementById('menu-items')?.scrollIntoView({ block: 'start' })"
     x-on:keydown.escape.window="cartOpen = false">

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

    @if ($order = $this->placedOrder())
        <x-ui.alert tone="primary" :title="__('Thank you! Your order number is :n', ['n' => $order->daily_number])">
            {{ __('The kitchen has it. Total :total.', ['total' => $format->format($order->total_minor)]) }}
        </x-ui.alert>
        <script>try{localStorage.setItem('ws-usual','1')}catch(e){}</script>
        <div class="ws-confetti" aria-hidden="true">@for ($i = 0; $i < 24; $i++)<i style="--i: {{ $i }}"></i>@endfor</div>
    @endif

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

    @if ($list['items']->isEmpty())
        <div class="mp-empty"><x-ui.icon name="{{ $searching ? 'search' : 'utensils' }}" class="size-8" />
            <p>{{ $searching ? __('No dishes match ":q".', ['q' => trim($q)]) : ($hours['open'] ? __('Nothing is being served right now. Please ask a member of staff.') : __('We are closed right now. Have a look at our opening hours and come back soon.')) }}</p>
            @if ($searching)<button type="button" class="btn btn-quiet" wire:click="$set('q', '')">{{ __('Show the full menu') }}</button>@endif
        </div>
    @else
        <div class="dc-grid">
            @foreach ($list['items'] as $item)
                <x-site.menu-card :item="$item" :format="$format" :live="true" :favourite="in_array($item->id, $favs, true)" />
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

    {{-- Floating cart button → cart drawer. --}}
    @if ($count > 0)
        <button type="button" class="mp-cartbar" x-on:click="cartOpen = true">
            <span class="mp-cartbar-count">{{ $count }}</span><span>{{ __('View cart') }}</span><x-money :minor="$this->total() + $this->tip()" :format="$format" />
        </button>
    @endif

    {{-- Cart drawer. --}}
    <div class="cd-scrim" x-show="cartOpen" x-cloak x-transition.opacity x-on:click="cartOpen = false; history.replaceState(history.state, '', location.pathname + location.search)"></div>
    <aside id="cart" class="cd" x-show="cartOpen" x-cloak x-transition:enter-start="is-off" x-transition:leave-end="is-off" x-trap.noscroll="cartOpen" role="dialog" aria-modal="true" aria-label="{{ __('Your order') }}">
        <button type="button" class="cd-close" x-on:click="cartOpen = false; history.replaceState(history.state, '', location.pathname + location.search)" aria-label="{{ __('Close cart') }}"><x-ui.icon name="x" class="size-5" /></button>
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
            <form wire:submit="place" class="panel grid gap-3 p-4">
                <h2 class="text-lg font-bold">{{ __('Your order') }}</h2>
                <ul class="grid gap-3">
                    @forelse ($cart as $i => $line)
                        <li class="mp-line" wire:key="line-{{ $i }}">
                            <div class="min-w-0">
                                <p class="font-semibold">{{ $line['quantity'] }} × {{ $line['name'] }}</p>
                                @if (($line['note'] ?? '') !== '')<p class="text-sm text-ink-soft">“{{ $line['note'] }}”</p>@endif
                            </div>
                            <div class="mp-line-side">
                                <x-money :minor="$line['unit'] * $line['quantity']" :format="$format" class="font-semibold" />
                                <div class="mc-stepper is-small" role="group" aria-label="{{ __('Quantity of :item', ['item' => $line['name']]) }}">
                                    <button type="button" wire:click="changeQuantity({{ $i }}, -1)" aria-label="{{ __('Fewer :item', ['item' => $line['name']]) }}"><x-ui.icon :name="$line['quantity'] > 1 ? 'minus' : 'x'" class="size-4" /></button>
                                    <span>{{ $line['quantity'] }}</span>
                                    <button type="button" wire:click="changeQuantity({{ $i }}, 1)" aria-label="{{ __('More :item', ['item' => $line['name']]) }}"><x-ui.icon name="plus" class="size-4" /></button>
                                </div>
                            </div>
                        </li>
                    @empty
                        <li class="mp-cart-empty"><x-ui.icon name="shopping-bag" class="size-7" />{{ __('Your order is empty. Add a dish to get started.') }}</li>
                    @endforelse
                </ul>
                @if ($website->tipsOn() && $cart !== [])
                    <fieldset class="grid gap-2"><legend class="font-medium">{{ __('Add a tip for the team') }}</legend>
                        <div class="flex flex-wrap gap-2">@foreach ([0, 10, 15, 20] as $pct)<label class="btn min-h-10 {{ $tipPercent === $pct ? 'btn-primary' : 'btn-quiet' }}"><input type="radio" class="sr-only" wire:model.live="tipPercent" value="{{ $pct }}">{{ $pct === 0 ? __('No tip') : $pct.'%' }}</label>@endforeach</div>
                        @if ($this->tip() > 0)<p class="flex justify-between text-sm"><span>{{ __('Tip') }}</span><x-money :minor="$this->tip()" :format="$format" /></p>@endif
                    </fieldset>
                @endif
                <p class="flex justify-between font-bold"><span>{{ __('Total') }}@if ($note = \App\Support\Website\Website::priceNote()) <small class="font-normal text-ink-soft">({{ $note }})</small>@endif</span><x-money :minor="$this->total() + $this->tip()" :format="$format" /></p>
                @if ($cart !== [])
                    <label id="checkout" class="grid scroll-mt-24 gap-1"><span class="font-medium">{{ __('Your name') }}</span><input type="text" wire:model="name" class="input" maxlength="80" autocomplete="name"></label>
                    @error('name')<p role="alert" class="text-sm text-danger">{{ $message }}</p>@enderror
                    @unless ($diningTable)
                        <label class="grid gap-1"><span class="font-medium">{{ __('Phone') }}</span><input type="tel" inputmode="tel" wire:model="phone" class="input" maxlength="32" autocomplete="tel"></label>
                    @endunless
                    @if (tenant() && app(\App\Support\Modules\TenantModules::class)->enabled(tenant(), 'growth'))
                        <label class="grid gap-1"><span class="font-medium">{{ __('Voucher or gift code') }}</span><input type="text" wire:model="code" class="input" maxlength="40"></label>
                    @endif
                    <label class="grid gap-1"><span class="font-medium">{{ __('Notes for the kitchen') }}</span><textarea wire:model="notes" class="input" rows="2" maxlength="200"></textarea></label>
                @endif
                @error('code')<p role="alert" class="text-sm text-danger">{{ $message }}</p>@enderror
                @error('lines')<p role="alert" class="text-sm text-danger">{{ $message }}</p>@enderror
                @error('cart')<p role="alert" class="text-sm text-danger">{{ $message }}</p>@enderror
                <button type="submit" class="btn btn-primary min-h-12" @disabled($cart === []) wire:loading.attr="disabled" wire:target="place">
                    <span wire:loading.remove wire:target="place">{{ __('Place order') }} · <x-money :minor="$this->total() + $this->tip()" :format="$format" /></span>
                    <span wire:loading wire:target="place">{{ __('Placing your order…') }}</span>
                </button>
            </form>
    </aside>

    {{-- Toast after adding, with Undo. --}}
    <div class="mp-toast" role="status" aria-live="polite" x-show="toast" x-cloak x-transition.opacity>
        <x-ui.icon name="check" class="size-4" /><span x-text="@js(__('Added')) + ' ' + toast"></span>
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
                        {{ __('Add :n to order', ['n' => $editingQty]) }} · <x-money :minor="$this->editingTotal()" :format="$format" />
                    </button>
                </div>
            </form>
        </div>
    @endif
</div>
