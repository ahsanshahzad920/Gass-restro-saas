@if (($items = $catalog->featured(10))->isNotEmpty())
    <section class="ws-section ws-featured" aria-labelledby="featured_slider-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'featured_slider', 'eyebrow' => __('Chef recommends'), 'title' => __('Our special dishes'), 'arrows' => true])
            <div class="ws-track" x-ref="track">
                @foreach ($items as $item)
                    @include($theme->view('partials.product'), ['item' => $item])
                @endforeach
            </div>
        </div>
    </section>
@endif
