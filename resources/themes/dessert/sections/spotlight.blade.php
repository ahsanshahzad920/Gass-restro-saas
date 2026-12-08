{{-- Spotlight: three big cards with a scalloped top (Sections › Spotlight: pick 3 items; else items on offer). --}}
@php($items = $catalog->picked($website->setting('spotlight_items', $site), $catalog->specials(3))->take(3))
@if ($items->isNotEmpty())
    @include('theme-dessert::partials.drip', ['class' => 'dz-drip-into-band'])
    <section class="dz-section dz-band ws-reveal" aria-labelledby="spotlight-title">
        <div class="ws-container">
            @include('theme-dessert::partials.title', ['id' => 'spotlight-title', 'kicker' => $website->heading('spotlight', __('Flexible prices'), 'subheading', $site), 'text' => $website->heading('spotlight', __('In the spotlight'), 'heading', $site)])
            <div class="dz-spot-grid">
                @foreach ($items as $item)<x-dessert.product-card :item="$item" variant="spotlight" />@endforeach
            </div>
        </div>
    </section>
    @include('theme-dessert::partials.drip', ['class' => 'dz-drip-from-band'])
@endif
