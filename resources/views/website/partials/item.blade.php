{{-- A dish card. $item; $layout: card (grid), row (compact list), big (signature). Clicking the name or
     photo opens the item modal; without JavaScript it goes to the order page with the item's options. --}}
@php
    $layout ??= 'card';
    $old = (int) $item->compare_at_minor > $item->price_minor ? (int) $item->compare_at_minor : null;
    $tags = $catalog->tags($item);
    $open = $catalog->addUrl($item);
    $modal = json_encode($catalog->modalData($item), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
@endphp
<article @class(['ws-item group', 'ws-item-'.$layout]) data-tags="{{ implode(' ', array_column($tags, 'key')) }}" data-spice="{{ $item->spice_level }}">
    <a href="{{ $open }}" class="ws-item-media" data-open-item="{{ $modal }}" tabindex="-1" aria-hidden="true">
        @include('website.partials.img', ['src' => $item->photoUrl(), 'alt' => $item->name, 'class' => 'ws-item-img', 'w' => 640, 'h' => 480])
        @if ($old && $layout !== 'row')<span class="ws-sticker">{{ __('Save :amount', ['amount' => $catalog->price($old - $item->price_minor)]) }}</span>@endif
    </a>
    <div class="ws-item-body">
        <h3 class="ws-item-name"><a href="{{ $open }}" data-open-item="{{ $modal }}">{{ $item->name }}</a></h3>
        @if ($layout !== 'row' && $item->description)<p class="ws-item-about">{{ $item->description }}</p>@endif
        @if ($tags !== [] || $item->spice_level > 0)
            <p class="ws-tags">
                @if ($item->spice_level > 0)<span class="ws-spice" aria-label="{{ __('Spice level :n of 3', ['n' => min(3, $item->spice_level)]) }}">@for ($i = 0; $i < min(3, $item->spice_level); $i++)<x-ui.icon name="flame" class="size-4" />@endfor</span>@endif
                @foreach ($tags as $tag)<span class="ws-tag">{{ $tag['label'] }}</span>@endforeach
            </p>
        @endif
        <div class="ws-item-foot">
            <p class="ws-price"><span>{{ $catalog->price($item->price_minor) }}</span>@if ($old)<s class="ws-price-old">{{ $catalog->price($old) }}</s>@endif</p>
            @if (app(\App\Support\Website\SiteCart::class)->needsChoice($item))
                <a href="{{ $open }}" data-open-item="{{ $modal }}" class="ws-btn ws-btn-solid ws-add" aria-label="{{ __('Choose options for :name', ['name' => $item->name]) }}"><span aria-hidden="true">+</span> {{ __('Add') }}</a>
            @else
                @include('website.partials.add-form', ['class' => 'ws-btn ws-btn-solid ws-add'])
            @endif
        </div>
    </div>
</article>
