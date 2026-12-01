{{-- Heritage product card. One white card: peach stage with a big round plate overlapping the top,
     one badge (-20% / Bestseller / New), a save heart, category eyebrow, name, description, meta row
     (heat, prep time, real rating), diet chips, then price and the add control: "+" that turns into a
     stepper synced with the session cart, "Customise" for dishes with required options, or "Sold out".
     The whole card opens the item modal; the name is the keyboard button for it. --}}
@props(['item'])
@php
    $catalog = app(\App\Support\Website\Catalog::class);
    $cart = app(\App\Support\Website\SiteCart::class);
    $old = (int) $item->compare_at_minor > $item->price_minor ? (int) $item->compare_at_minor : null;
    $badge = $catalog->badge($item);
    $soldOut = (bool) $item->sold_out_until?->isFuture();
    $needs = $cart->needsChoice($item);
    $allTags = $catalog->tags($item);
    $chips = array_values(array_filter($allTags, fn ($t) => in_array($t['key'], ['halal', 'v', 'vg', 'gf', 'has-nuts'], true)));
    $modal = json_encode($catalog->modalData($item), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    $rating = (float) ($item->reviews_avg_rating ?? 0);
    $reviews = (int) ($item->reviews_count ?? 0);
@endphp
<article {{ $attributes->merge(['class' => 'hc-card'.($soldOut ? ' is-out' : '')]) }} data-open-item="{{ $modal }}" data-tags="{{ implode(' ', array_column($allTags, 'key')) }}" data-cat="{{ $item->menu_category_id }}">
    <div class="hc-stage">
        <span class="hc-disc" aria-hidden="true"></span>
        @include('website.partials.img', ['src' => $item->photoUrl(), 'alt' => $item->name, 'class' => 'hc-plate', 'w' => 400, 'h' => 400])
        @if ($badge)<span class="hc-badge">{{ $badge }}</span>@endif
        <button type="button" class="hc-heart" data-fav="{{ $item->id }}" aria-pressed="false" aria-label="{{ __('Save :name', ['name' => $item->name]) }}"><x-ui.icon name="heart" class="size-4" /></button>
    </div>
    <p class="hc-eyebrow">{{ $item->menuCategory?->name }}</p>
    <h3 class="hc-name"><button type="button" data-open-item="{{ $modal }}">{{ $item->name }}</button></h3>
    @if ($item->description)<p class="hc-desc">{{ $item->description }}</p>@endif
    @if ($item->spice_level > 0 || $item->prep_minutes || $reviews > 0)
        <p class="hc-meta">
            @if ($item->spice_level > 0)
                <span class="hc-heat" aria-label="{{ __('Spice level :n of 3', ['n' => min(3, $item->spice_level)]) }}">@for ($i = 1; $i <= 3; $i++)<x-ui.icon name="flame" @class(['size-3.5', 'is-on' => $i <= $item->spice_level]) />@endfor</span>
            @endif
            @if ($item->prep_minutes)<span class="inline-flex items-center gap-1"><x-ui.icon name="clock" class="size-3.5" />{{ __(':n min', ['n' => $item->prep_minutes]) }}</span>@endif
            @if ($reviews > 0)<span class="inline-flex items-center gap-1"><x-ui.icon name="star" class="size-3.5 fill-current text-[#F59E0B]" />{{ number_format($rating, 1) }} ({{ $reviews }})</span>@endif
        </p>
    @endif
    @if ($chips !== [])
        <p class="hc-chips">
            @foreach (array_slice($chips, 0, 3) as $chip)<span>{{ $chip['label'] }}</span>@endforeach
            @if (count($chips) > 3)<span>+{{ count($chips) - 3 }}</span>@endif
        </p>
    @endif
    <div class="hc-foot">
        <p class="hc-price">{{ $catalog->price($item->price_minor) }}@if ($old)<s>{{ $catalog->price($old) }}</s>@endif</p>
        @if ($soldOut)
            <span class="hc-soldout">{{ __('Sold out') }}</span>
        @elseif ($needs)
            {{-- "Customise" until it is in the cart; then a stepper whose "+" opens the options again. --}}
            <div class="hc-qty is-choose" data-qty-for="{{ $item->id }}" data-qty="{{ $cart->quantities()[$item->id] ?? 0 }}">
                <button type="button" class="hc-step" data-qty-dec aria-label="{{ __('Remove one :name', ['name' => $item->name]) }}"><x-ui.icon name="minus" class="size-4" /></button>
                <span class="hc-count" data-qty-count aria-live="polite">{{ $cart->quantities()[$item->id] ?? 0 }}</span>
                <button type="button" class="hc-plus" data-open-item="{{ $modal }}" aria-label="{{ __('Customise :name', ['name' => $item->name]) }}"><x-ui.icon name="plus" class="hc-plus-icon size-5" /><span class="hc-plus-text">{{ __('Customise') }}</span></button>
            </div>
        @else
            <div class="hc-qty" data-qty-for="{{ $item->id }}" data-qty="{{ $cart->quantities()[$item->id] ?? 0 }}">
                <button type="button" class="hc-step" data-qty-dec aria-label="{{ __('Remove one :name', ['name' => $item->name]) }}"><x-ui.icon name="minus" class="size-4" /></button>
                <span class="hc-count" data-qty-count aria-live="polite">{{ $cart->quantities()[$item->id] ?? 0 }}</span>
                <form method="post" action="{{ route('tenant.site.cart.add') }}" class="contents">
                    <input type="hidden" name="item" value="{{ $item->id }}">
                    <button type="submit" class="hc-plus" data-qty-inc aria-label="{{ __('Add :name to cart', ['name' => $item->name]) }}"><x-ui.icon name="plus" class="size-5" /></button>
                </form>
            </div>
        @endif
    </div>
</article>
