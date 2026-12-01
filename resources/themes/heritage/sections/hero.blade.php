@php
    $rating = (float) $website->setting('google_rating', $site);
    $halal = $catalog->items()->contains('is_halal', true);
@endphp
<section class="ws-hero ws-heritage-hero" aria-labelledby="hero-title">
    <div class="ws-container grid items-center gap-10 pb-16 pt-28 md:grid-cols-[1.05fr_1fr] md:pb-24 md:pt-36">
        <div>
            <p class="ws-eyebrow">{{ tenant()->name }}</p>
            <h1 id="hero-title" class="ws-heritage-h1 mt-4">{{ $website->setting('hero_headline', $site) ?? __('Slow-cooked recipes, served the modern way') }}</h1>
            <p class="mt-6 max-w-xl text-lg opacity-85">{{ $website->setting('hero_subtext', $site) ?? ($site->tagline ?: __('Family recipes, spices ground in-house and a table waiting for you.')) }}</p>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('tenant.site.menu') }}" class="ws-btn ws-btn-solid">{{ __('Order now') }}</a>
                @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))<a href="{{ route('tenant.site.reservations') }}" class="ws-btn ws-btn-outline">{{ __('Book a table') }}</a>@endif
            </div>
            <ul class="ws-hero-facts mt-8">
                @if ($rating > 0)<li><span class="flex text-[var(--ws-gold)]" aria-hidden="true">@for ($i = 1; $i <= 5; $i++)<x-ui.icon name="star" @class(['size-4', 'fill-current' => $i <= round($rating)]) />@endfor</span><span>{{ __(':n on Google', ['n' => number_format($rating, 1)]) }}</span></li>@endif
                <li><x-ui.icon name="clock" class="size-4 text-[var(--ws-gold)]" />{{ __('Pickup in :n min', ['n' => $website->setting('pickup_minutes', $site) ?? 20]) }}</li>
                @if ($halal)<li><x-ui.icon name="badge-check" class="size-4 text-[var(--ws-gold)]" />{{ __('Halal') }}</li>@endif
            </ul>
        </div>
        @include('website.partials.scene', ['scene' => 'heritage', 'class' => 'ws-heritage-scene', 'alt' => __('Our signature dish')])
    </div>
    @include('theme-heritage::partials.divider')
</section>
