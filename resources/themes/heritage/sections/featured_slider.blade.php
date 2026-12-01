@php($items = $catalog->featured(10))
@if ($items->isNotEmpty())
    <section class="hx-section ws-reveal" aria-labelledby="featured_slider-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="hx-container">
            <h2 id="featured_slider-title" class="hx-h2 text-center">{{ $website->heading('featured_slider', __('Our Special Desi Food'), 'heading', $site) }}</h2>
            <div class="ws-track hx-card-track mt-12" x-ref="track" tabindex="0" aria-label="{{ __('Special dishes, scroll sideways') }}">
                @foreach ($items as $item)<x-heritage.product-card :item="$item" />@endforeach
            </div>
            @include('theme-heritage::partials.dots', ['count' => $items->count()])
        </div>
    </section>
@endif
