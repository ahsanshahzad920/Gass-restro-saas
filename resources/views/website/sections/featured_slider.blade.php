@if (($items = $catalog->featured(10))->isNotEmpty())
    <section class="ws-section ws-featured" aria-labelledby="featured_slider-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'featured_slider', 'eyebrow' => __('Chef recommends'), 'title' => __('Our special dishes'), 'arrows' => true])
            <div class="ws-track dc-track" x-ref="track">
                @foreach ($items as $item)
                    <x-site.menu-card :item="$item" :format="\App\Support\Money\MoneyFormat::for(tenant())" />
                @endforeach
            </div>
        </div>
    </section>
@endif
