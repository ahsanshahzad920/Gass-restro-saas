{{-- Bite hero: full-width slider of product slides on a near-black textured band. Text and buttons on
     the left, the cut-out product on the right, round arrows. Keyboard: arrow keys when focused. --}}
@php
    $slides = \App\Models\SiteBlock::query()->shown('hero')->with('media')->get()->map(function ($s) use ($catalog) {
        $item = $catalog->find($s->meta['menu_item_id'] ?? null);

        return ['title' => $s->title, 'text' => $s->subtitle, 'eyebrow' => $s->body, 'image' => $s->image() ?? $item?->photoUrl(), 'item' => $item, 'link' => $s->link, 'label' => $s->link_label];
    });
    if ($slides->isEmpty()) {
        $slides = $catalog->featured(3)->map(fn ($i) => ['title' => $i->name, 'text' => $i->description, 'eyebrow' => $catalog->price($i->price_minor), 'image' => $i->photoUrl(), 'item' => $i, 'link' => null, 'label' => null]);
    }
@endphp
@if ($slides->isNotEmpty())
    <section class="ws-hero ws-bite-hero relative" aria-roledescription="carousel" aria-label="{{ __('Highlights') }}" x-data="wsSlider({ auto: 7000 })" @keydown="keys($event)">
        <div class="ws-track ws-track-1 py-0" x-ref="track" tabindex="0" aria-live="polite">
            @foreach ($slides as $i => $slide)
                <div class="ws-container grid min-h-[34rem] items-center gap-8 py-14 md:grid-cols-2" role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} / {{ $slides->count() }}">
                    <div>
                        @if ($slide['eyebrow'])<p class="ws-eyebrow">{{ $slide['eyebrow'] }}</p>@endif
                        @if ($i === 0)
                            <h1 class="mt-3 text-5xl font-bold uppercase leading-[1.05] sm:text-6xl lg:text-7xl">{{ $slide['title'] }}</h1>
                        @else
                            <p class="ws-h mt-3 text-5xl font-bold uppercase leading-[1.05] sm:text-6xl lg:text-7xl">{{ $slide['title'] }}</p>
                        @endif
                        @if ($slide['text'])<p class="mt-5 max-w-lg text-lg opacity-80">{{ $slide['text'] }}</p>@endif
                        <div class="mt-8 flex flex-wrap gap-3">
                            @if ($slide['item'])
                                <a href="{{ $catalog->addUrl($slide['item']) }}" class="ws-btn ws-btn-solid"><x-ui.icon name="shopping-bag" class="size-4" />{{ __('Add to cart') }}</a>
                            @else
                                <a href="{{ $slide['link'] ?: route('tenant.site.menu') }}" class="ws-btn ws-btn-solid">{{ $slide['label'] ?: __('Discover menu') }}</a>
                            @endif
                            @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))<a href="{{ route('tenant.site.reservations') }}" class="ws-btn ws-btn-outline">{{ __('Book a table') }}</a>@endif
                        </div>
                    </div>
                    <div class="relative justify-self-center">
                        <span class="absolute inset-[8%] rounded-full bg-[var(--ws-primary)] opacity-20 blur-3xl" aria-hidden="true"></span>
                        @include('website.partials.img', ['src' => $slide['image'], 'alt' => $slide['title'], 'class' => 'ws-shape-blob relative aspect-square w-full max-w-md object-cover drop-shadow-2xl', 'eager' => $i === 0, 'w' => 720, 'h' => 720])
                    </div>
                </div>
            @endforeach
        </div>
        @if ($slides->count() > 1)
            <div class="pointer-events-none absolute inset-x-0 top-1/2 hidden -translate-y-1/2 justify-between px-4 lg:flex">
                <button type="button" class="ws-arrow pointer-events-auto bg-black/30" @click="prev()" aria-label="{{ __('Previous slide') }}"><x-ui.icon name="chevron-left" class="size-5" /></button>
                <button type="button" class="ws-arrow pointer-events-auto bg-black/30" @click="next(true)" aria-label="{{ __('Next slide') }}"><x-ui.icon name="chevron-right" class="size-5" /></button>
            </div>
            <div class="ws-container flex gap-2 pb-8 lg:hidden">
                <button type="button" class="ws-arrow" @click="prev()" aria-label="{{ __('Previous slide') }}"><x-ui.icon name="chevron-left" class="size-5" /></button>
                <button type="button" class="ws-arrow" @click="next(true)" aria-label="{{ __('Next slide') }}"><x-ui.icon name="chevron-right" class="size-5" /></button>
            </div>
        @endif
    </section>
@endif
