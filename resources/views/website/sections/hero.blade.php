{{-- Hero slides from the content, or the featured dishes when none are written yet. --}}
@php
    $slides = \App\Models\SiteBlock::query()->shown('hero')->with('media')->get()->map(fn ($s) => [
        'title' => $s->title, 'text' => $s->subtitle, 'image' => $s->image() ?? $catalog->find($s->meta['menu_item_id'] ?? null)?->photoUrl(),
        'label' => $s->link_label ?: __('Discover menu'), 'link' => $s->link ?: route('tenant.site.menu'), 'item' => $catalog->find($s->meta['menu_item_id'] ?? null),
    ]);
    if ($slides->isEmpty()) {
        $slides = $catalog->featured(3)->map(fn ($i) => ['title' => $i->name, 'text' => $i->description ?? $site->tagline, 'image' => $i->photoUrl(), 'label' => __('Discover menu'), 'link' => route('tenant.site.menu'), 'item' => $i]);
    }
    if ($slides->isEmpty()) {
        $slides = collect([['title' => tenant()->name, 'text' => $site->tagline, 'image' => null, 'label' => __('Discover menu'), 'link' => route('tenant.site.menu'), 'item' => null]]);
    }
@endphp
<section class="ws-hero" aria-roledescription="carousel" aria-label="{{ __('Highlights') }}" x-data="wsSlider({ auto: 7000 })" @keydown="keys($event)">
    <div class="ws-track ws-track-1" x-ref="track">
        @foreach ($slides as $i => $slide)
            <div class="ws-container grid items-center gap-8 py-12 md:grid-cols-2 md:py-20" role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} / {{ $slides->count() }}">
                <div>
                    <h1 class="text-4xl font-bold leading-tight sm:text-5xl lg:text-6xl">{{ $slide['title'] }}</h1>
                    @if ($slide['text'])<p class="mt-5 max-w-xl text-lg opacity-85">{{ $slide['text'] }}</p>@endif
                    <div class="mt-8 flex flex-wrap gap-3">
                        <a href="{{ $slide['link'] }}" class="ws-btn ws-btn-solid">{{ $slide['label'] }}</a>
                        @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))<a href="{{ route('tenant.site.reservations') }}" class="ws-btn ws-btn-outline">{{ __('Book a table') }}</a>@endif
                    </div>
                </div>
                @include('website.partials.img', ['src' => $slide['image'], 'alt' => $slide['title'], 'class' => 'ws-shape-blob aspect-square w-full max-w-lg justify-self-center object-cover', 'eager' => $i === 0])
            </div>
        @endforeach
    </div>
    @if ($slides->count() > 1)
        <div class="ws-container -mt-6 flex justify-center gap-2 pb-6">
            @foreach ($slides as $i => $slide)
                <button type="button" class="size-3 rounded-full bg-current" :class="index === {{ $i }} ? 'opacity-100' : 'opacity-30'" @click="go({{ $i }})" aria-label="{{ __('Slide :n', ['n' => $i + 1]) }}" :aria-current="index === {{ $i }}"></button>
            @endforeach
        </div>
    @endif
</section>
