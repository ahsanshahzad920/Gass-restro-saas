{{-- Heritage product card: a tombstone frame (outer --softer, inner --soft) holding a round dish, an
     "Add to Cart" pill half over the frame's bottom edge, then name and price. Diet tags and heat
     level sit top-left. Items with required options open the item modal; others add at once. --}}
@props(['item'])
@php
    $catalog = app(\App\Support\Website\Catalog::class);
    $old = (int) $item->compare_at_minor > $item->price_minor ? (int) $item->compare_at_minor : null;
    $tags = array_values(array_filter($catalog->tags($item), fn ($t) => in_array($t['key'], ['v', 'vg', 'gf', 'halal'], true)));
    $modal = json_encode($catalog->modalData($item), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    $open = $catalog->addUrl($item);
    $bagIcon = (string) \App\Support\Design\Icon::svg('shopping-bag', 'size-4', null);
@endphp
<article {{ $attributes->merge(['class' => 'hx-card']) }} data-tags="{{ implode(' ', array_column($catalog->tags($item), 'key')) }}" data-spice="{{ $item->spice_level }}">
    <div class="hx-frame">
        <div class="hx-frame-inner">
            @if ($tags !== [] || $item->spice_level > 0)
                <p class="hx-card-tags">
                    @foreach ($tags as $tag)<span>{{ $tag['label'] }}</span>@endforeach
                    @if ($item->spice_level > 0)<span class="hx-heat" aria-label="{{ __('Spice level :n of 3', ['n' => min(3, $item->spice_level)]) }}">@for ($i = 0; $i < min(3, $item->spice_level); $i++)<x-ui.icon name="flame" class="size-3.5" />@endfor</span>@endif
                </p>
            @endif
            <a href="{{ $open }}" data-open-item="{{ $modal }}" class="hx-dish-link" tabindex="-1" aria-hidden="true">
                @include('website.partials.img', ['src' => $item->photoUrl(), 'alt' => $item->name, 'class' => 'hx-dish', 'w' => 320, 'h' => 320])
            </a>
        </div>
        @if (app(\App\Support\Website\SiteCart::class)->needsChoice($item))
            <a href="{{ $open }}" data-open-item="{{ $modal }}" class="hx-add" aria-label="{{ __('Choose options for :name', ['name' => $item->name]) }}"><x-ui.icon name="shopping-bag" class="size-4" />{{ __('Add to Cart') }}</a>
        @else
            @include('website.partials.add-form', ['item' => $item, 'formClass' => 'hx-add-form', 'class' => 'hx-add', 'label' => $bagIcon.e(__('Add to Cart'))])
        @endif
    </div>
    <h3 class="hx-card-name"><a href="{{ $open }}" data-open-item="{{ $modal }}" title="{{ $item->name }}">{{ $item->name }}</a></h3>
    <p class="hx-card-price">{{ $catalog->price($item->price_minor) }}@if ($old)<s>{{ $catalog->price($old) }}</s>@endif</p>
</article>
