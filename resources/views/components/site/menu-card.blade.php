{{-- The dish card (menu page, home "featured dishes", anywhere dishes are listed). Horizontal: photo (~42%) with
     one badge, name + heart, rating only when real reviews exist, 2-line description, accent price (struck
     compare-at when discounted), − qty + stepper and "Add to cart" (or "Choose options"). Sold out: grey overlay.
     No photo: the theme surface with the category image or a neutral icon. Theme tokens only.
     $live: inside the menu page (Livewire actions); otherwise buttons lead to /menu?add= (opens the item sheet). --}}
@props(['item', 'format', 'live' => false, 'favourite' => false, 'closed' => false])
@php
    $catalog = app(\App\Support\Website\Catalog::class);
    $photo = $item->photoUrl();
    $soldOut = (bool) $item->sold_out_until?->isFuture();
    $needsChoice = app(\App\Support\Website\SiteCart::class)->needsChoice($item);
    $badge = $item->badge === 'none' ? null : ($catalog->badge($item) ?? ($item->spice_level > 0 ? __('Spicy') : ($item->is_featured ? __('Popular') : null)));
    $reviews = (int) ($item->reviews_count ?? 0);
    $rating = (float) ($item->reviews_avg_rating ?? 0);
    $old = (int) $item->compare_at_minor > $item->price_minor ? (int) $item->compare_at_minor : null;
    $from = $item->variations->where('is_active', true)->min('price_minor');
    $categoryImage = $photo ? null : $item->menuCategory?->photoUrl();
    $sheet = route('tenant.site.menu', ['add' => $item->id]);
    $compact = fn (int $n): string => $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.').'k' : (string) $n;
@endphp
<article @class(['dc', 'is-out' => $soldOut]) wire:key="dc-{{ $item->id }}" @if ($live) x-data="{ q: 1, added: false, busy: false }" x-on:cart-added.window="if ($event.detail.item === {{ $item->id }}) { added = true; setTimeout(() => added = false, 1600) }" @endif>
    <div class="dc-media">
        @if ($live)
            <button type="button" class="dc-media-btn" wire:click="open({{ $item->id }})" @disabled($soldOut) aria-label="{{ __('View :item', ['item' => $item->name]) }}">
        @else
            <a href="{{ $sheet }}" class="dc-media-btn" aria-label="{{ __('View :item', ['item' => $item->name]) }}">
        @endif
            @if ($photo)
                <img src="{{ $photo }}" alt="" loading="lazy" decoding="async" width="640" height="640" sizes="(min-width: 1024px) 260px, 42vw">
            @elseif ($categoryImage)
                <img src="{{ $categoryImage }}" alt="" loading="lazy" decoding="async" width="640" height="640" class="is-category">
            @else
                <span class="dc-placeholder" aria-hidden="true"><x-ui.icon name="utensils" class="size-10" /></span>
            @endif
        @if ($live)</button>@else</a>@endif
        @if ($soldOut)
            <span class="dc-badge is-out">{{ __('Sold out') }}</span>
        @elseif ($badge)
            <span class="dc-badge">{{ $badge }}</span>
        @endif
    </div>

    <div class="dc-body">
        <div class="dc-head">
            <h3 class="dc-name">
                @if ($live)<button type="button" wire:click="open({{ $item->id }})" @disabled($soldOut)>{{ $item->name }}</button>@else<a href="{{ $sheet }}">{{ $item->name }}</a>@endif
            </h3>
            @if ($live)
                <button type="button" @class(['dc-fav', 'is-on' => $favourite]) wire:click="toggleFavourite({{ $item->id }})" aria-pressed="{{ $favourite ? 'true' : 'false' }}"
                        aria-label="{{ $favourite ? __('Remove :item from favourites', ['item' => $item->name]) : __('Save :item to favourites', ['item' => $item->name]) }}"><x-ui.icon name="heart" class="size-5" /></button>
            @endif
        </div>
        @if ($reviews > 0)
            <p class="dc-rating" aria-label="{{ __('Rated :r out of 5 from :n reviews', ['r' => number_format($rating, 1), 'n' => $reviews]) }}">
                <span class="dc-stars" style="--r: {{ round($rating, 1) }}" aria-hidden="true">★★★★★</span>
                <strong>{{ number_format($rating, 1) }}</strong> <span>({{ trans_choice(':n review|:n reviews', $reviews, ['n' => $compact($reviews)]) }})</span>
            </p>
        @endif
        @if ($item->description)<p class="dc-desc">{{ $item->description }}</p>@endif

        <div class="dc-foot">
            <p class="dc-price">
                @if ($from !== null)<span class="dc-from">{{ __('from') }}</span>@endif
                <x-money :minor="(int) ($from ?? $item->price_minor)" :format="$format" />
                @if ($old)<s class="dc-was"><x-money :minor="$old" :format="$format" /></s>@endif
            </p>
            <div class="dc-actions">
                @if ($soldOut)
                    <button type="button" class="dc-add" disabled>{{ __('Sold out') }}</button>
                @elseif ($closed)
                    {{-- Closed: ordering is paused, but viewing the dish stays available above. --}}
                    <button type="button" class="dc-add" disabled>{{ __('Opens later') }}</button>
                @elseif ($needsChoice)
                    @if ($live)
                        <button type="button" class="dc-add" wire:click="open({{ $item->id }})" aria-label="{{ __('Choose options for :item', ['item' => $item->name]) }}"><x-ui.icon name="sliders-horizontal" class="size-4" />{{ __('Choose options') }}</button>
                    @else
                        <a href="{{ $sheet }}" class="dc-add" aria-label="{{ __('Choose options for :item', ['item' => $item->name]) }}"><x-ui.icon name="sliders-horizontal" class="size-4" />{{ __('Choose options') }}</a>
                    @endif
                @elseif ($live)
                    <span class="dc-incart" x-show="$store.cart.qtyOf({{ $item->id }}) > 0" x-cloak x-text="$store.cart.qtyOf({{ $item->id }}) + ' {{ __('in cart') }}'"></span>
                    <div class="dc-qty" role="group" aria-label="{{ __('Quantity of :item', ['item' => $item->name]) }}">
                        <button type="button" x-on:click="q = Math.max(1, q - 1)" :disabled="q <= 1" aria-label="{{ __('One fewer :item', ['item' => $item->name]) }}"><x-ui.icon name="minus" class="size-4" /></button>
                        <span x-text="q" aria-live="polite">1</span>
                        <button type="button" x-on:click="q = Math.min(20, q + 1)" aria-label="{{ __('One more :item', ['item' => $item->name]) }}"><x-ui.icon name="plus" class="size-4" /></button>
                    </div>
                    {{-- BUG-02: loading is scoped to this card's own button (its Alpine `busy`), so adding one
                         dish never disables every other card's Add button. --}}
                    <button type="button" class="dc-add" :class="added && 'is-added'" :disabled="busy"
                            x-on:click="busy = true; const revert = $store.cart.add({{ $item->id }}, q, {{ (int) $item->price_minor }}); $wire.$island('cart').addQty({{ $item->id }}, q).then(() => { q = 1 }).catch(() => { revert(); $dispatch('cart-failed') }).finally(() => busy = false)"
                            aria-label="{{ __('Add :item to cart', ['item' => $item->name]) }}">
                        <span x-show="!added" class="inline-flex items-center gap-1.5"><x-ui.icon name="shopping-cart" class="size-4" />{{ __('Add to cart') }}</span>
                        <span x-show="added" x-cloak class="inline-flex items-center gap-1.5"><x-ui.icon name="check" class="size-4" />{{ __('Added') }}</span>
                    </button>
                @else
                    <a href="{{ $sheet }}" class="dc-add" aria-label="{{ __('Add :item to cart', ['item' => $item->name]) }}"><x-ui.icon name="shopping-cart" class="size-4" />{{ __('Add to cart') }}</a>
                @endif
            </div>
        </div>
    </div>
</article>
