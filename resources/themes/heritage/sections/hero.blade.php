{{-- Hero: text left; on the right an orange blob (with a faint line pattern) carrying a collage of
     top-down dishes that float gently. Images: admin "Hero images" (up to 6), else featured dishes. --}}
@php
    $collage = $site->getMedia('hero_images')->take(6)->map(fn ($m) => ['src' => $m->getUrl('card'), 'alt' => (string) ($m->getCustomProperty('alt') ?: $m->name)]);
    if ($collage->isEmpty()) {
        $collage = $catalog->featured(6)->merge($catalog->items())->unique('id')->filter(fn ($i) => $i->photoUrl())->take(6)->map(fn ($i) => ['src' => $i->photoUrl(), 'alt' => $i->name]);
    }
    $collage = $collage->unique('src')->values();
    $rating = (float) $website->setting('google_rating', $site);
    // Optional big platter photo (Sections › Hero › Main image, 1920×900): replaces the collage, fades into the page.
    // No main photo set: prefer the restaurant's own gallery shot over the dish collage when one exists.
    $main = $website->images('hero', 'web', $site)[0] ?? $website->galleryHero('web');
    $slides = collect([[
        'title' => $website->heading('hero', $website->copy('hero_headline', $site), 'heading', $site),
        'text' => $website->heading('hero', $website->copy('hero_subtext', $site), 'text', $site),
        'link' => $website->link('hero', route('tenant.site.menu'), 'link', $site), 'label' => $website->heading('hero', __('Order Now'), 'button', $site),
    ]])->merge(\App\Models\SiteBlock::query()->shown('hero')->limit(5)->get()->map(fn ($b) => ['title' => $b->title, 'text' => $b->subtitle ?: $b->body, 'link' => $b->link ?: route('tenant.site.menu'), 'label' => $b->link_label ?: __('Order Now')]))->values();
@endphp
@push('website-head')
    @foreach ($collage->take(3) as $img)<link rel="preload" as="image" href="{{ $img['src'] }}">@endforeach
@endpush
<section class="hx-hero" aria-labelledby="hero-title" x-data="{ i: 0, n: {{ $slides->count() }}, init() { if (this.n > 1 && ! matchMedia('(prefers-reduced-motion: reduce)').matches) setInterval(() => this.i = (this.i + 1) % this.n, 7000) } }">
    <div class="hx-container hx-hero-grid">
        <div class="hx-hero-copy">
            @foreach ($slides as $k => $slide)
                <div @if ($k > 0) x-cloak @endif x-show="i === {{ $k }}" x-transition.opacity.duration.500ms>
                    @if ($k === 0)<h1 id="hero-title" class="hx-h1">{{ $slide['title'] }}</h1>@else<p class="hx-h1" role="heading" aria-level="2">{{ $slide['title'] }}</p>@endif
                    @if ($slide['text'])<p class="hx-hero-text">{{ $slide['text'] }}</p>@endif
                    <div class="mt-8 flex flex-wrap gap-3">
                        <a href="{{ $slide['link'] }}" class="hx-btn">{{ $slide['label'] }}</a>
                        @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))<a href="{{ $website->link('hero', route('tenant.site.reservations'), 'link2', $site) }}" class="hx-btn hx-btn-outline">{{ $website->heading('hero', __('Book a Table'), 'button2', $site) }}</a>@endif
                    </div>
                </div>
            @endforeach
            @if ($slides->count() > 1)
                <div class="hx-dots justify-start" role="group" aria-label="{{ __('Slides') }}">@foreach ($slides as $k => $slide)<button type="button" class="hx-dot" :class="i === {{ $k }} && 'is-active'" @click="i = {{ $k }}" aria-label="{{ __('Go to slide :n', ['n' => $k + 1]) }}"></button>@endforeach</div>
            @endif
            <ul class="hx-hero-facts">
                @if ($rating > 0)<li><x-ui.icon name="star" class="size-4 fill-current text-[var(--hx-brand)]" /><strong>{{ number_format($rating, 1) }}</strong> {{ __('Google') }}</li>@endif
                @if ($catalog->items()->contains('is_halal', true))<li><x-ui.icon name="badge-check" class="size-4 text-[var(--hx-brand)]" />{{ __('Halal') }}</li>@endif
                <li><x-ui.icon name="clock" class="size-4 text-[var(--hx-brand)]" />{{ __('Pickup :n min', ['n' => $website->setting('pickup_minutes', $site) ?? 20]) }}</li>
            </ul>
        </div>
        @if ($main)
        <div class="hx-hero-photo" aria-hidden="true"><img src="{{ $main['src'] }}" @if ($main['srcset']) srcset="{{ $main['srcset'] }}" sizes="(min-width: 1024px) 55vw, 100vw" @endif alt="" width="1200" height="900" fetchpriority="high" decoding="async"></div>
        @elseif ($collage->isEmpty())
        <div class="hx-hero-empty" aria-hidden="true">
            <svg viewBox="0 0 400 400" focusable="false"><g fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="200" cy="210" r="130" /><circle cx="200" cy="210" r="96" stroke-dasharray="2 10" /><path d="M168 70c-10 14 10 22 0 36M200 62c-10 14 10 22 0 36M232 70c-10 14 10 22 0 36" /><path d="M40 150v120M30 150v34c0 8 20 8 20 0v-34M360 150c-16 18-16 52 0 60v60" /></g></svg>
        </div>
        @else
        <div class="hx-hero-art" aria-hidden="true">
            <svg class="hx-blob" viewBox="0 0 600 560" preserveAspectRatio="xMidYMid meet">
                <defs><pattern id="hx-mandala" width="90" height="90" patternUnits="userSpaceOnUse"><g fill="none" stroke="#fff" stroke-width="1.2"><circle cx="45" cy="45" r="30" /><circle cx="45" cy="45" r="18" /><path d="M45 5v80M5 45h80M17 17l56 56M73 17L17 73" /></g></pattern></defs>
                <path d="M310 18C470 18 594 128 594 282S474 546 310 546 22 436 22 282 150 18 310 18z" fill="var(--hx-brand)" />
                <path d="M310 18C470 18 594 128 594 282S474 546 310 546 22 436 22 282 150 18 310 18z" fill="url(#hx-mandala)" opacity=".08" />
            </svg>
            <div class="hx-collage">
                @foreach ($collage as $i => $img)
                    <img src="{{ $img['src'] }}" alt="" class="hx-plate hx-plate-{{ $i + 1 }}" width="360" height="360" @if ($i < 3) loading="eager" fetchpriority="high" @else loading="lazy" @endif decoding="async">
                @endforeach
            </div>
        </div>
        @endif
    </div>
</section>
