{{-- Masala hero: split layout, big serif headline on the left, the dish in a brush-edged frame on the right. --}}
@php
    $slides = \App\Models\SiteBlock::query()->shown('hero')->with('media')->get()->map(fn ($s) => [
        'title' => $s->title, 'text' => $s->subtitle, 'eyebrow' => $s->body,
        'image' => $s->image() ?? $catalog->find($s->meta['menu_item_id'] ?? null)?->photoUrl(),
        'label' => $s->link_label ?: __('Discover menu'), 'link' => $s->link ?: route('tenant.site.menu'),
    ]);
    if ($slides->isEmpty()) {
        $slides = collect([['title' => $site->tagline ?: tenant()->name, 'text' => $site->about ? \Illuminate\Support\Str::limit((string) $site->about, 160) : null, 'eyebrow' => tenant()->name,
            'image' => $catalog->featured(1)->first()?->photoUrl(), 'label' => __('Discover menu'), 'link' => route('tenant.site.menu')]]);
    }
@endphp
<section class="ws-hero ws-masala-hero relative overflow-hidden" aria-roledescription="carousel" aria-label="{{ __('Highlights') }}" x-data="wsSlider({ auto: 8000 })" @keydown="keys($event)">
    <svg class="pointer-events-none absolute -start-16 top-10 size-64 opacity-20" viewBox="0 0 200 200" aria-hidden="true"><path d="M100 10c30 40 70 50 80 90-20 50-60 80-80 90-20-10-60-40-80-90 10-40 50-50 80-90z" fill="var(--ws-primary)" /></svg>
    <div class="ws-track ws-track-1" x-ref="track">
        @foreach ($slides as $i => $slide)
            <div class="ws-container grid items-center gap-10 py-12 md:grid-cols-[1.1fr_1fr] md:py-20" role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} / {{ $slides->count() }}">
                <div class="relative z-10">
                    @if ($slide['eyebrow'])<p class="ws-eyebrow">{{ $slide['eyebrow'] }}</p>@endif
                    @if ($i === 0)
                        <h1 class="mt-3 text-4xl font-bold leading-tight sm:text-5xl lg:text-6xl">{{ $slide['title'] }}</h1>
                    @else
                        <p class="ws-h mt-3 text-4xl font-bold leading-tight sm:text-5xl lg:text-6xl">{{ $slide['title'] }}</p>
                    @endif
                    @if ($slide['text'])<p class="mt-5 max-w-xl text-lg opacity-85">{{ $slide['text'] }}</p>@endif
                    <div class="mt-8 flex flex-wrap gap-3">
                        <a href="{{ $slide['link'] }}" class="ws-btn ws-btn-solid">{{ $slide['label'] }}</a>
                        @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))<a href="{{ route('tenant.site.reservations') }}" class="ws-btn ws-btn-outline">{{ __('Book a table') }}</a>@endif
                    </div>
                </div>
                <div class="relative justify-self-center">
                    <span class="ws-masala-ring absolute inset-6 -z-0 rounded-full" aria-hidden="true"></span>
                    @include('website.partials.img', ['src' => $slide['image'], 'alt' => $slide['title'], 'class' => 'ws-shape-brush relative aspect-square w-full max-w-md object-cover', 'eager' => $i === 0, 'w' => 720, 'h' => 720])
                </div>
            </div>
        @endforeach
    </div>
    @if ($slides->count() > 1)
        <div class="ws-container flex gap-2 pb-8">
            @foreach ($slides as $i => $slide)
                <button type="button" class="h-2.5 rounded-full bg-[var(--ws-accent)] transition-all" :class="index === {{ $i }} ? 'w-8' : 'w-2.5 opacity-40'" @click="go({{ $i }})" aria-label="{{ __('Slide :n', ['n' => $i + 1]) }}" :aria-current="index === {{ $i }}"></button>
            @endforeach
        </div>
    @endif
</section>
