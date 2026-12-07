@php($items = $catalog->featured(10))
@if ($items->isNotEmpty())
    <section class="hx-section ws-reveal" aria-labelledby="featured_slider-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="hx-container">
            @include('theme-heritage::partials.title', ['id' => 'featured_slider-title', 'kicker' => __('From our kitchen'), 'text' => $website->heading('featured_slider', $website->copy('featured_heading', $site), 'heading', $site)])
            <div class="ws-track dc-track" x-ref="track" tabindex="0" aria-label="{{ __('Special dishes, scroll sideways') }}">
                @foreach ($items as $item)<x-site.menu-card :item="$item" :format="\App\Support\Money\MoneyFormat::for(tenant())" />@endforeach
            </div>
            @include('theme-heritage::partials.dots', ['count' => $items->count()])
        </div>
    </section>
@endif
