@if (($items = $catalog->items()->take(12))->isNotEmpty())
    <section class="ws-section ws-product-slider" aria-labelledby="product_slider-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'product_slider', 'eyebrow' => __('Fresh from the kitchen'), 'title' => __('Popular right now'), 'arrows' => true])
            <div class="ws-track" x-ref="track">
                @foreach ($items as $item)
                    @include($theme->view('partials.product'), ['item' => $item])
                @endforeach
            </div>
        </div>
    </section>
@endif
