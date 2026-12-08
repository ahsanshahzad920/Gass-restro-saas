{{-- Special items: the owner's picks (Sections › Special items) or automatic (bestsellers, then featured). --}}
@php($items = $catalog->picked($website->setting('special_items', $site), $catalog->popular(10)))
@if ($items->isNotEmpty())
    @include('theme-dessert::partials.drip', ['class' => 'dz-drip-into-band'])
    <section class="dz-section dz-band ws-reveal" aria-labelledby="featured_slider-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="ws-container">
            @include('theme-dessert::partials.title', ['id' => 'featured_slider-title', 'kicker' => $website->heading('featured_slider', __('Today’s specials'), 'subheading', $site), 'text' => $website->heading('featured_slider', __('Our special items'), 'heading', $site)])
            <div class="ws-track dz-item-track" x-ref="track" tabindex="0" aria-label="{{ __('Special items, scroll sideways') }}">
                @foreach ($items as $item)<x-dessert.product-card :item="$item" />@endforeach
            </div>
            @include('theme-dessert::partials.dots', ['count' => $items->count()])
        </div>
    </section>
    @include('theme-dessert::partials.drip', ['class' => 'dz-drip-from-band'])
@endif
