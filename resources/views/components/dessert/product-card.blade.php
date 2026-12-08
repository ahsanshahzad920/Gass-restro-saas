{{-- Dessert card: the photo in a scalloped frame with a thin copper line, name, price + struck Was price,
     and the add control (on hover / focus on desktop, always on touch). Same cart hooks as every card:
     "+" becomes a stepper, "Customise" opens the item sheet for dishes with options, "Sold out" otherwise.
     variant="spotlight": big serif name, description and the photo at the bottom. --}}
@props(['item', 'variant' => 'card'])
@php
    $catalog = app(\App\Support\Website\Catalog::class);
    $cart = app(\App\Support\Website\SiteCart::class);
    $old = (int) $item->compare_at_minor > $item->price_minor ? (int) $item->compare_at_minor : null;
    $badge = $catalog->badge($item);
    $soldOut = (bool) $item->sold_out_until?->isFuture();
    $qty = $cart->quantities()[$item->id] ?? 0;
    $modal = json_encode($catalog->modalData($item), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
@endphp
<article {{ $attributes->merge(['class' => 'dz-card dz-card-'.$variant.($soldOut ? ' is-out' : '')]) }} data-open-item="{{ $modal }}" data-cat="{{ $item->menu_category_id }}">
    @if ($variant === 'spotlight')
        <h3 class="dz-spot-name"><button type="button" data-open-item="{{ $modal }}">{{ $item->name }}</button></h3>
        <p class="dz-price">{{ $catalog->price($item->price_minor) }}@if ($old)<s>{{ $catalog->price($old) }}</s>@endif</p>
        @if ($item->description)<p class="dz-spot-desc">{{ $item->description }}</p>@endif
    @endif
    <div class="dz-frame">
        <span class="dz-scallop">@include('website.partials.img', ['src' => $item->photoUrl(), 'alt' => $item->name, 'class' => 'dz-img', 'w' => 480, 'h' => 480])</span>
        @if ($badge)<span class="dz-badge">{{ $badge }}</span>@endif
    </div>
    @if ($variant !== 'spotlight')
        <h3 class="dz-name"><button type="button" data-open-item="{{ $modal }}">{{ $item->name }}</button></h3>
        <p class="dz-price">{{ $catalog->price($item->price_minor) }}@if ($old)<s>{{ $catalog->price($old) }}</s>@endif</p>
    @endif
    <div class="dz-add">
        @if ($soldOut)
            <span class="dz-soldout">{{ __('Sold out') }}</span>
        @else
            <div @class(['dz-qty', 'is-choose' => $cart->needsChoice($item)]) data-qty-for="{{ $item->id }}" data-qty="{{ $qty }}">
                <button type="button" class="dz-step" data-qty-dec aria-label="{{ __('Remove one :name', ['name' => $item->name]) }}"><x-ui.icon name="minus" class="size-4" /></button>
                <span class="dz-count" data-qty-count aria-live="polite">{{ $qty }}</span>
                @if ($cart->needsChoice($item))
                    <button type="button" class="dz-plus" data-open-item="{{ $modal }}" aria-label="{{ __('Choose options for :name', ['name' => $item->name]) }}"><x-ui.icon name="plus" class="dz-plus-icon size-4" /><span class="dz-plus-text">{{ __('Add to cart') }}</span></button>
                @else
                    <form method="post" action="{{ route('tenant.site.cart.add') }}" class="contents">
                        <input type="hidden" name="item" value="{{ $item->id }}">
                        <button type="submit" class="dz-plus" data-qty-inc aria-label="{{ __('Add :name to cart', ['name' => $item->name]) }}"><x-ui.icon name="plus" class="dz-plus-icon size-4" /><span class="dz-plus-text">{{ __('Add to cart') }}</span></button>
                    </form>
                @endif
            </div>
        @endif
    </div>
</article>
