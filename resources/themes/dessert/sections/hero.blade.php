<section class="ws-hero ws-dessert-hero" aria-labelledby="hero-title" data-tint-hero>
    @include('website.partials.scene', ['scene' => 'dessert', 'class' => 'ws-dessert-scene', 'alt' => __('A waffle cone with two scoops')])
    <div class="ws-container ws-dessert-hero-copy relative z-10 grid justify-items-center pt-28 text-center md:pt-32">
        <p class="ws-pill-label">{{ tenant()->name }}</p>
        <h1 id="hero-title" class="ws-dessert-h1 mt-5">{{ $website->setting('hero_headline', $site) ?? __('Scoops, shakes & sweet moments') }}</h1>
        <p class="mt-5 max-w-xl text-lg">{{ $website->setting('hero_subtext', $site) ?? ($site->tagline ?: __('Small-batch gelato and made-to-order treats.')) }}</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ route('tenant.site.menu') }}" class="ws-btn ws-btn-solid">{{ __('Order now') }}</a>
            <a href="#menu" class="ws-btn ws-btn-glass">{{ __('See flavours') }}</a>
        </div>
        <div class="mt-6">@include('website.partials.open-badge')</div>
    </div>
</section>
