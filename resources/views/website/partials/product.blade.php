{{-- One product. $item (MenuItem); $layout 'card' or 'list'. Desi extras (spice, veg, halal, serves) and
     dessert extras (option chips, contains note) show only when the theme asks via variants.card. --}}
@php
    $layout ??= 'card';
    $style = $theme->variants['card'] ?? 'plain';
    $old = (int) $item->compare_at_minor > $item->price_minor ? (int) $item->compare_at_minor : null;
    $rating = $item->reviews_avg_rating ?? null;
@endphp
<article @class(['ws-card ws-product group flex h-full', 'flex-col' => $layout === 'card', 'items-center gap-4 p-3' => $layout === 'list'])>
    <div @class(['relative', 'w-24 shrink-0 sm:w-28' => $layout === 'list'])>
        @include('website.partials.img', ['src' => $item->photoUrl(), 'alt' => $item->name, 'class' => $layout === 'list' ? 'aspect-square w-full rounded-full object-cover' : 'ws-img'])
        @if ($old && $layout === 'card')
            <span class="ws-chip absolute start-3 top-3">{{ __('Offer') }}</span>
        @endif
    </div>
    <div @class(['flex flex-1 flex-col gap-2', 'p-4' => $layout === 'card'])>
        <div class="flex items-start justify-between gap-2">
            <h3 class="text-lg font-bold leading-snug">{{ $item->name }}</h3>
            @if ($style === 'desi' && $item->is_veg !== null)
                <span class="ws-veg {{ $item->is_veg ? '' : 'is-nonveg' }} mt-1 shrink-0" role="img" aria-label="{{ $item->is_veg ? __('Vegetarian') : __('Non-vegetarian') }}"></span>
            @endif
        </div>
        @if ($rating)
            <p class="flex items-center gap-1 text-sm" aria-label="{{ __('Rated :n out of 5', ['n' => number_format((float) $rating, 1)]) }}">
                @for ($i = 1; $i <= 5; $i++)<x-ui.icon name="star" @class(['size-4', 'fill-current text-[var(--ws-primary)]' => $i <= round((float) $rating), 'opacity-30' => $i > round((float) $rating)]) />@endfor
            </p>
        @endif
        @if ($item->description)
            <p class="line-clamp-2 text-sm opacity-80">{{ $item->description }}</p>
        @endif
        @if ($style === 'desi')
            <div class="flex flex-wrap items-center gap-2 text-xs">
                @if ($item->spice_level > 0)
                    <span class="inline-flex items-center text-[#c0392b]" aria-label="{{ __('Spice level :n of 3', ['n' => min(3, $item->spice_level)]) }}">@for ($i = 0; $i < min(3, $item->spice_level); $i++)<x-ui.icon name="flame" class="size-4" />@endfor</span>
                @endif
                @if ($item->is_halal)<span class="ws-chip">{{ __('Halal') }}</span>@endif
                @if ($item->serves)<span class="opacity-80">{{ trans_choice('Serves :n|Serves :n', $item->serves, ['n' => $item->serves]) }}</span>@endif
            </div>
        @elseif ($style === 'dessert')
            @if ($chips = $catalog->chips($item))
                <div class="flex flex-wrap gap-1">@foreach ($chips as $chip)<span class="ws-chip">{{ $chip }}</span>@endforeach</div>
            @endif
            @if ($item->contains_note)
                <p class="text-xs italic opacity-75">{{ $item->contains_note }}</p>
            @endif
        @endif
        <div class="mt-auto flex items-center justify-between gap-3 pt-2">
            <p class="font-bold tabular-nums"><span class="text-lg text-[var(--color-primary-ink)]">{{ $catalog->price($item->price_minor) }}</span>
                @if ($old)<span class="ws-price-old ms-1 text-sm">{{ $catalog->price($old) }}</span>@endif</p>
            <a href="{{ $catalog->addUrl($item) }}" class="ws-btn ws-btn-solid min-h-10 px-4 py-1 text-sm" aria-label="{{ __('Add :name to cart', ['name' => $item->name]) }}"><x-ui.icon name="shopping-bag" class="size-4" />{{ __('Add') }}</a>
        </div>
    </div>
</article>
