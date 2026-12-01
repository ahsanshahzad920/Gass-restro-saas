{{-- Scoop: "Special dessert items" slider on a dark chocolate band. --}}
@if (($items = $catalog->specials(10))->isNotEmpty())
    <section class="ws-section ws-scoop-dark ws-scoop-band" aria-labelledby="special_offers-title" x-data="wsSlider({ auto: 6000 })" @keydown="keys($event)">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'special_offers', 'eyebrow' => __('Made today'), 'title' => __('Special dessert items'), 'arrows' => true])
            <div class="ws-track" x-ref="track">
                @foreach ($items as $item)
                    @include($theme->view('partials.product'), ['item' => $item])
                @endforeach
            </div>
        </div>
    </section>
@endif
