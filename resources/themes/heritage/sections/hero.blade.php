{{-- Hero: text left; on the right an orange blob (with a faint line pattern) carrying a collage of
     top-down dishes that float gently. Images: admin "Hero images" (up to 6), else featured dishes. --}}
@php
    $collage = $site->getMedia('hero_images')->take(6)->map(fn ($m) => ['src' => $m->getUrl('card'), 'alt' => (string) ($m->getCustomProperty('alt') ?: $m->name)]);
    if ($collage->isEmpty()) {
        $collage = $catalog->featured(6)->merge($catalog->items())->unique('id')->filter(fn ($i) => $i->photoUrl())->take(6)->map(fn ($i) => ['src' => $i->photoUrl(), 'alt' => $i->name]);
    }
    $collage = $collage->values();
    $rating = (float) $website->setting('google_rating', $site);
@endphp
@push('website-head')
    @foreach ($collage->take(3) as $img)<link rel="preload" as="image" href="{{ $img['src'] }}">@endforeach
@endpush
<section class="hx-hero" aria-labelledby="hero-title">
    <div class="hx-container hx-hero-grid">
        <div class="hx-hero-copy">
            <h1 id="hero-title" class="hx-h1">{{ $website->setting('hero_headline', $site) ?? __('Tradition Meets Taste — Desi Dining Elevated') }}</h1>
            <p class="hx-hero-text">{{ $website->setting('hero_subtext', $site) ?? ($site->tagline ?: __('Slow-cooked curries, smoky grills and fresh naan, made the way our family always has.')) }}</p>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('tenant.site.menu') }}" class="hx-btn">{{ __('Order Now') }}</a>
                @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))<a href="{{ route('tenant.site.reservations') }}" class="hx-btn hx-btn-outline">{{ __('Book a Table') }}</a>@endif
            </div>
            <ul class="hx-hero-facts">
                @if ($rating > 0)<li><x-ui.icon name="star" class="size-4 fill-current text-[var(--hx-brand)]" /><strong>{{ number_format($rating, 1) }}</strong> {{ __('Google') }}</li>@endif
                @if ($catalog->items()->contains('is_halal', true))<li><x-ui.icon name="badge-check" class="size-4 text-[var(--hx-brand)]" />{{ __('Halal') }}</li>@endif
                <li><x-ui.icon name="clock" class="size-4 text-[var(--hx-brand)]" />{{ __('Pickup :n min', ['n' => $website->setting('pickup_minutes', $site) ?? 20]) }}</li>
            </ul>
        </div>
        <div class="hx-hero-art" aria-hidden="true">
            <svg class="hx-blob" viewBox="0 0 600 560" preserveAspectRatio="xMidYMid slice">
                <defs><pattern id="hx-mandala" width="90" height="90" patternUnits="userSpaceOnUse"><g fill="none" stroke="#fff" stroke-width="1.2"><circle cx="45" cy="45" r="30" /><circle cx="45" cy="45" r="18" /><path d="M45 5v80M5 45h80M17 17l56 56M73 17L17 73" /></g></pattern></defs>
                <path d="M120 40C220-10 380 10 470 60s150 160 120 270-120 200-240 220S80 520 40 420 20 90 120 40z" fill="var(--hx-brand)" />
                <path d="M120 40C220-10 380 10 470 60s150 160 120 270-120 200-240 220S80 520 40 420 20 90 120 40z" fill="url(#hx-mandala)" opacity=".08" />
            </svg>
            <div class="hx-collage">
                @foreach ($collage as $i => $img)
                    <img src="{{ $img['src'] }}" alt="" class="hx-plate hx-plate-{{ $i + 1 }}" width="360" height="360" @if ($i < 3) loading="eager" fetchpriority="high" @else loading="lazy" @endif decoding="async">
                @endforeach
            </div>
        </div>
    </div>
</section>
