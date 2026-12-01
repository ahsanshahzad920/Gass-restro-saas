<section class="ws-hero ws-ff-hero" aria-labelledby="hero-title">
    <div class="ws-container grid items-center gap-8 py-12 md:grid-cols-[1.1fr_1fr] md:py-20">
        <div>
            <div class="flex flex-wrap gap-2">
                @include('website.partials.open-badge')
                <span class="ws-ff-badge"><x-ui.icon name="clock" class="size-4" />{{ __('Ready in ~:n min', ['n' => $website->setting('pickup_minutes', $site) ?? 15]) }}</span>
            </div>
            <h1 id="hero-title" class="ws-ff-h1 mt-5">{{ $website->setting('hero_headline', $site) ?? __('SMASHED. STACKED. SERVED FAST.') }}</h1>
            <p class="mt-5 max-w-lg text-lg">{{ $website->setting('hero_subtext', $site) ?? ($site->tagline ?: __('Order in seconds, pick up hot.')) }}</p>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="#menu" class="ws-btn ws-btn-solid ws-ff-cta">{{ __('Order now') }}</a>
                <a href="#menu" class="ws-btn ws-btn-outline">{{ __('View menu') }}</a>
            </div>
        </div>
        @include('website.partials.scene', ['scene' => 'fastfood', 'class' => 'ws-ff-scene', 'alt' => __('A stacked smash burger')])
    </div>
</section>
