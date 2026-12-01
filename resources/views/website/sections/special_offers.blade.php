@if (($items = $catalog->specials(8))->isNotEmpty())
    <section class="ws-section ws-specials" aria-labelledby="special_offers-title" x-data="wsSlider({ auto: 6000 })" @keydown="keys($event)">
        <div class="ws-container grid gap-8 lg:grid-cols-[1fr_2fr]">
            <div class="ws-specials-panel relative isolate flex flex-col justify-end overflow-hidden rounded-[var(--ws-radius)] p-8">
                @include('website.partials.img', ['src' => $items->first()->photoUrl(), 'alt' => '', 'class' => 'absolute inset-0 -z-10 h-full w-full object-cover opacity-40'])
                <p class="ws-eyebrow">{{ $website->heading('special_offers', __('Limited time'), 'subheading', $site) }}</p>
                <h2 id="special_offers-title" class="ws-title mt-2">{{ $website->heading('special_offers', __('Special offered items'), 'heading', $site) }}</h2>
                <div class="mt-6 flex gap-2">
                    <button type="button" class="ws-arrow" @click="prev()" aria-label="{{ __('Previous') }}"><x-ui.icon name="chevron-left" class="size-5" /></button>
                    <button type="button" class="ws-arrow" @click="next()" aria-label="{{ __('Next') }}"><x-ui.icon name="chevron-right" class="size-5" /></button>
                </div>
            </div>
            <div class="ws-track ws-track-3 min-w-0" x-ref="track">
                @foreach ($items as $item)
                    @include($theme->view('partials.product'), ['item' => $item])
                @endforeach
            </div>
        </div>
    </section>
@endif
