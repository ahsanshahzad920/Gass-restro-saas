{{-- Spotlight: three highlight cards (Sections › Spotlight: pick 3 items; else items on offer): name, price + Was price, description, photo, add to cart. --}}
@php($items = $catalog->picked($website->setting('spotlight_items', $site), $catalog->specials(3))->take(3))
@if ($items->isNotEmpty())
    <section class="hx-section hx-soft-bg ws-reveal" aria-labelledby="spotlight-title">
        <div class="hx-container">
            @include('theme-heritage::partials.title', ['id' => 'spotlight-title', 'kicker' => $website->heading('spotlight', __('Flexible prices'), 'subheading', $site), 'text' => $website->heading('spotlight', __('Chef’s spotlight'), 'heading', $site)])
            <div class="hx-spot-grid">
                @foreach ($items as $item)<x-heritage.product-card :item="$item" class="hx-spot" />@endforeach
            </div>
        </div>
    </section>
@endif
