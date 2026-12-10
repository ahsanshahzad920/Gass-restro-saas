{{-- Hero: centred two-line serif heading, short text, "Discover more" + "Book a table", full-bleed photo
     (Sections › Hero › Background, 1920×900) under a dark overlay, four floating desserts in organic frames
     (Sections › Hero › Floating images, 600×600 transparent). Hero slides (Website › Hero slides) rotate with dots. --}}
@php
    // No owner-set hero photo: fall back to the restaurant's own strongest gallery shot.
    $bg = $website->images('hero', 'web', $site)[0] ?? $website->galleryHero('web');
    $floats = collect($website->images('hero_floats', 'card', $site))->take(4);
    if ($floats->isEmpty()) {
        $floats = $catalog->featured(8)->filter(fn ($i) => $i->photoUrl())->take(4)->map(fn ($i) => ['src' => $i->photoUrl(), 'srcset' => '', 'alt' => ''])->values();
    }
    $first = [
        'title' => $website->heading('hero', $website->copy('hero_headline', $site), 'heading', $site),
        'text' => $website->heading('hero', $website->copy('hero_subtext', $site), 'text', $site),
        'link' => $website->link('hero', route('tenant.site.menu'), 'link', $site),
        'label' => $website->heading('hero', __('Discover more'), 'button', $site),
        'img' => $bg['src'] ?? null,
    ];
    $slides = \App\Models\SiteBlock::query()->shown('hero')->with('media')->limit(5)->get()->map(fn ($s) => [
        'title' => $s->title, 'text' => $s->subtitle ?: $s->body, 'link' => $s->link, 'label' => $s->link_label, 'img' => $s->image() ?? $first['img'],
    ]);
    $all = collect([$first])->merge($slides)->values();
    $reservations = \App\Filament\Restaurant\RestaurantResource::moduleOn('reservations');
@endphp
@if ($first['img'])
    @push('website-head')<link rel="preload" as="image" href="{{ $first['img'] }}">@endpush
@endif
<section class="dz-hero" aria-labelledby="hero-title" x-data="{ i: 0, n: {{ $all->count() }}, t: null, init() { if (this.n > 1 && ! matchMedia('(prefers-reduced-motion: reduce)').matches) this.t = setInterval(() => this.i = (this.i + 1) % this.n, 7000) } }" @mouseenter="clearInterval(t)" @focusin="clearInterval(t)">
    @foreach ($all as $k => $slide)
        <div class="dz-hero-bg" @if ($k > 0) x-cloak @endif x-show="i === {{ $k }}" x-transition.opacity.duration.700ms>
            @if ($slide['img'])<img src="{{ $slide['img'] }}" @if ($k === 0 && ($bg['srcset'] ?? '')) srcset="{{ $bg['srcset'] }}" sizes="100vw" @endif alt="" width="1920" height="900" @if ($k === 0) fetchpriority="high" @else loading="lazy" @endif decoding="async">@endif
        </div>
    @endforeach
    <div class="dz-hero-floats" aria-hidden="true">
        @foreach (['flower', 'blob', 'star', 'petal'] as $k => $shape)
            <span class="dz-float dz-float-{{ $k + 1 }} dz-shape-{{ $shape }}">
                @if ($img = $floats[$k] ?? null)<img src="{{ $img['src'] }}" @if ($img['srcset']) srcset="{{ $img['srcset'] }}" sizes="(min-width: 1024px) 260px, 120px" @endif alt="" width="300" height="300" loading="lazy" decoding="async">@endif
            </span>
        @endforeach
    </div>
    <div class="ws-container dz-hero-copy">
        @foreach ($all as $k => $slide)
            <div @if ($k > 0) x-cloak @endif x-show="i === {{ $k }}" x-transition.opacity.duration.500ms>
                @if ($k === 0)<h1 id="hero-title" class="dz-h1">{{ $slide['title'] }}</h1>@else<p class="dz-h1" role="heading" aria-level="2">{{ $slide['title'] }}</p>@endif
                @if ($slide['text'])<p class="dz-hero-text">{{ $slide['text'] }}</p>@endif
                <div class="dz-hero-cta">
                    <a href="{{ $slide['link'] ?: route('tenant.site.menu') }}" class="dz-btn">{{ $slide['label'] ?: __('Discover more') }}</a>
                    @if ($reservations)<a href="{{ $website->link('hero', route('tenant.site.reservations'), 'link2', $site) }}" class="dz-btn dz-btn-cream">{{ $website->heading('hero', __('Book a table'), 'button2', $site) }}</a>@endif
                </div>
            </div>
        @endforeach
        @if ($all->count() > 1)
            <div class="dz-dots" role="group" aria-label="{{ __('Slides') }}">
                @foreach ($all as $k => $slide)<button type="button" class="dz-dot" :class="i === {{ $k }} && 'is-active'" @click="i = {{ $k }}" aria-label="{{ __('Go to slide :n', ['n' => $k + 1]) }}" :aria-current="(i === {{ $k }}).toString()"></button>@endforeach
            </div>
        @endif
    </div>
</section>
@include('theme-dessert::partials.drip', ['class' => 'dz-drip-hero'])
