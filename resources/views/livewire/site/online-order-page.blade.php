@php
    $format = \App\Support\Money\MoneyFormat::for(tenant());
    $website = app(\App\Support\Website\Website::class);
    $site = $website->site();
    $hours = \App\Support\Website\Hours::state($this->branch());
    $eta = (int) ($website->setting('pickup_minutes', $site) ?? 20);
    $layout = $website->setting('menu_layout', $site) === 'list' ? 'list' : 'grid';
    $qty = $this->plainQuantities();
    $all = $items->flatten();
    $searching = trim($q) !== '';
    $popular = $searching ? collect() : $all->where('is_featured', true)->reject(fn ($i) => (bool) $i->sold_out_until?->isFuture())->take(8);
    $visible = $categories->filter(fn ($c) => $items->has($c->id))->values();
    $initial = $cat !== null ? 'c-'.$cat : null;
    $keep = array_filter(['table' => $table, 'menu' => $menuKey]);
    $count = (int) array_sum(array_column($cart, 'quantity'));
    $uber = $website->setting('ubereats_url', $site);
    $door = $website->setting('doordash_url', $site);
@endphp
<div class="mp" data-mp-count="{{ $count }}" x-data="{ toast: null, timer: null }" x-on:cart-added.window="toast = $event.detail.name; clearTimeout(timer); timer = setTimeout(() => toast = null, 3500)">
    {{-- Store header: who, open now, how long, and how you are ordering. --}}
    <header class="mp-store">
        <div class="mp-store-main">
            <h1 class="mp-title">{{ tenant()->name }}</h1>
            <p class="mp-facts">
                @if ($hours['label'] !== '')
                    <span @class(['mp-open', 'is-open' => $hours['open']]) role="status"><span class="mp-dot" aria-hidden="true"></span>{{ $hours['label'] }}</span>
                @endif
                <span class="mp-eta"><x-ui.icon name="clock" class="size-4" />{{ $diningTable ? __('Served at your table') : __('Pickup in ~:n min', ['n' => $eta]) }}</span>
            </p>
        </div>
        <div class="mp-store-mode">
            @if ($diningTable)
                <p class="mp-table"><x-ui.icon name="utensils" class="size-4" />{{ __('Table :name', ['name' => $diningTable->name]) }} · {{ __('pay at the counter or when we bring the bill') }}</p>
            @else
                @include('website.partials.mode-switch')
                <p class="mp-mode-note" x-data x-show="$store.order.mode === 'delivery'" x-cloak>
                    @if ($uber || $door)
                        {{ __('Delivered by our partners:') }} @if ($uber)<a href="{{ $uber }}" target="_blank" rel="noopener">Uber Eats</a>@endif @if ($door)<a href="{{ $door }}" target="_blank" rel="noopener">DoorDash</a>@endif
                    @else
                        {{ __('Delivery is coming soon. Pickup is ready when you are.') }}
                    @endif
                </p>
                <p class="mp-mode-note" x-data x-show="$store.order.mode === 'dinein'" x-cloak>{{ __('At the restaurant? Scan the QR code on your table to order to it.') }}</p>
            @endif
        </div>
    </header>

    @if ($order = $this->placedOrder())
        <x-ui.alert tone="primary" :title="__('Thank you! Your order number is :n', ['n' => $order->daily_number])">
            {{ __('The kitchen has it. Total :total.', ['total' => $format->format($order->total_minor)]) }}
        </x-ui.alert>
        <script>try{localStorage.setItem('ws-usual','1')}catch(e){}</script>
        <div class="ws-confetti" aria-hidden="true">@for ($i = 0; $i < 24; $i++)<i style="--i: {{ $i }}"></i>@endfor</div>
    @endif

    <div class="mp-grid">
        <div class="mp-main">
            {{-- Sticky category bar: scroll-spy chips (links keep /menu/{category} working) and instant search. --}}
            <nav class="mp-bar" aria-label="{{ __('Menu categories') }}" x-data="menuSpy(@js($initial))" x-on:keydown.escape="closeSearch()">
                <div class="mp-chips" x-ref="chips" x-show="!searchOpen">
                    @foreach ($visible as $c)
                        <a href="{{ $c->slug ? route('tenant.online-menu', ['slug' => $c->slug, ...$keep]) : '#c-'.$c->id }}" class="mp-chip" data-target="c-{{ $c->id }}"
                           :class="active === 'c-{{ $c->id }}' && 'is-active'" :aria-current="active === 'c-{{ $c->id }}' ? 'true' : null" x-on:click.prevent="go('c-{{ $c->id }}', $el.href)">{{ $c->name }}</a>
                    @endforeach
                </div>
                <div class="mp-search" :class="searchOpen && 'is-open'">
                    <button type="button" class="mp-search-btn" x-show="!searchOpen" x-on:click="openSearch()" aria-label="{{ __('Search the menu') }}"><x-ui.icon name="search" class="size-5" /></button>
                    <label class="mp-search-field" x-show="searchOpen" x-cloak>
                        <span class="sr-only">{{ __('Search the menu') }}</span>
                        <x-ui.icon name="search" class="size-5" />
                        <input type="search" x-ref="search" wire:model.live.debounce.250ms="q" placeholder="{{ __('Search dishes') }}" autocomplete="off">
                        <button type="button" x-on:click="closeSearch(); $wire.set('q', '')" aria-label="{{ __('Close search') }}"><x-ui.icon name="x" class="size-5" /></button>
                    </label>
                </div>
            </nav>

            @if ($searching)
                <p class="mp-count" role="status">{{ trans_choice(':n dish matches ":q"|:n dishes match ":q"', $all->count(), ['n' => $all->count(), 'q' => trim($q)]) }}</p>
                @if ($all->isEmpty())
                    <div class="mp-empty"><x-ui.icon name="search" class="size-8" /><p>{{ __('No dishes match ":q".', ['q' => trim($q)]) }}</p><button type="button" class="btn btn-quiet" wire:click="$set('q', '')">{{ __('Show the full menu') }}</button></div>
                @endif
            @endif

            @if ($popular->count() >= 2)
                <section class="mp-popular" aria-labelledby="popular-title">
                    <h2 id="popular-title" class="mp-h2">{{ __('Popular') }}</h2>
                    <ul class="mp-rail">
                        @foreach ($popular as $item)
                            <x-site.menu-card :item="$item" :qty="$qty[$item->id] ?? 0" :format="$format" layout="grid" wire:key="pop-{{ $item->id }}" />
                        @endforeach
                    </ul>
                </section>
            @endif

            @forelse ($visible as $c)
                <section id="c-{{ $c->id }}" class="mp-section" data-cat-section aria-labelledby="h-{{ $c->id }}">
                    <h2 id="h-{{ $c->id }}" class="mp-h2">{{ $c->name }}</h2>
                    <ul @class(['mp-items', 'mp-items-'.$layout])>
                        @foreach ($items[$c->id] as $item)
                            <x-site.menu-card :item="$item" :qty="$qty[$item->id] ?? 0" :format="$format" :layout="$layout" />
                        @endforeach
                    </ul>
                </section>
            @empty
                @unless ($searching)
                    <div class="mp-empty"><x-ui.icon name="utensils" class="size-8" /><p>{{ $hours['open'] ? __('Nothing is being served right now. Please ask a member of staff.') : __('We are closed right now. Have a look at our opening hours and come back soon.') }}</p></div>
                @endunless
            @endforelse
        </div>

        {{-- Cart: sticky on desktop; the floating bar below jumps to it on phones. --}}
        <aside id="cart" class="mp-cart scroll-mt-24" aria-label="{{ __('Your order') }}">
            @if (($upsell = $this->upsell())->isNotEmpty())
                <div class="mp-upsell panel">
                    <p class="font-bold">{{ __('Goes well with') }}</p>
                    <ul class="grid gap-2">
                        @foreach ($upsell as $u)
                            <li class="flex items-center justify-between gap-2"><span class="min-w-0 truncate">{{ $u->name }}</span>
                                <button type="button" class="btn btn-quiet min-h-11" wire:click="add({{ $u->id }})" aria-label="{{ __('Add :item', ['item' => $u->name]) }}"><x-ui.icon name="plus" class="size-4" /><x-money :minor="$u->price_minor" :format="$format" /></button></li>
                        @endforeach
                    </ul>
                    <button type="button" class="mp-upsell-close" wire:click="$set('justAdded', null)" aria-label="{{ __('Hide suggestions') }}"><x-ui.icon name="x" class="size-4" /></button>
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
    </div>

    {{-- Phones: floating cart bar. --}}
    @if ($count > 0)
        <a href="#cart" class="mp-cartbar">
            <span class="mp-cartbar-count">{{ $count }}</span>
            <span>{{ __('View cart') }}</span>
            <x-money :minor="$this->total() + $this->tip()" :format="$format" />
        </a>
    @endif

    {{-- Toast after adding. --}}
    <div class="mp-toast" role="status" aria-live="polite" x-show="toast" x-cloak x-transition.opacity>
        <x-ui.icon name="check" class="size-4" /><span x-text="@js(__('Added')) + ' ' + toast"></span>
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
