@props(['title' => null, 'description' => null, 'settings', 'pages' => collect(), 'footer' => null, 'jsonLd' => []])
@php
    $app = config('app.name');
    $logo = $settings->get('branding.logo_light');
    $favicon = $settings->get('branding.favicon');
    $primary = $settings->get('branding.primary_color');
    $ga = $settings->get('integrations.ga_id');
    $pixel = $settings->get('integrations.meta_pixel');
    $pageTitle = $title ? $title.' | '.$app : ($settings->get('landing.seo_title') ?: $app.' · '.__('Restaurant ordering, POS and websites'));
    $desc = $description ?: ($settings->get('landing.seo_description') ?: __(':app: online ordering, POS, kitchen screen, reservations and a website for your restaurant, in one place.', ['app' => $app]));
    $ogImage = $settings->get('landing.og_image') ?: \App\Support\Seo\OgImage::url($app, __('Restaurant ordering, POS and websites'), '#161a33');
    $socials = array_filter(['Instagram' => $settings->get('landing.social_instagram'), 'Facebook' => $settings->get('landing.social_facebook'), 'LinkedIn' => $settings->get('landing.social_linkedin')]);
    // No footer row yet (fresh or restored database): the default copy. A footer an admin hid stays hidden.
    $footer ??= ($row = \App\Models\LandingSection::query()->where('key', 'footer')->first()) !== null
        ? ($row->is_visible ? $row : null)
        : new \App\Models\LandingSection(['key' => 'footer', 'content' => \App\Support\Platform\LandingDefaults::sections()['footer'], 'is_visible' => true]);
    $f = $footer?->content ?? [];
    if ($pages->isEmpty()) {
        $pages = \App\Models\Page::query()->where('status', \App\Enums\PublishStatus::Published)->get(['id', 'slug', 'title']);
    }
    $email = $settings->get('platform.support_email');
    $currencies = \App\Models\PlanPrice::query()->where('is_active', true)->distinct()->orderBy('currency_code')->pluck('currency_code')->all() ?: ['USD'];
    $defaultCurrency = in_array('USD', $currencies, true) ? 'USD' : $currencies[0];
    $page = fn (string $slug): ?string => $pages->firstWhere('slug', $slug) ? \App\Http\Controllers\LandingController::pageUrl($slug) : null;
    // Stored links: /p/{slug} becomes the page's clean URL, and #section links always point at the home page.
    // Section links: plain #anchors on the home page, /#anchors everywhere else.
    $sectionBase = request()->routeIs('home') ? '' : rtrim(route('home'), '/').'/';
    $link = fn (string $u): string => preg_match('#^/p/([a-z0-9-]+)$#', $u, $m) ? \App\Http\Controllers\LandingController::pageUrl($m[1]) : (str_starts_with($u, '#') ? $sectionBase.$u : (str_starts_with($u, '/') ? url($u) : $u));
    $company = collect($f['items'] ?? [])->map(fn ($l) => ['label' => $l['title'], 'url' => $link($l['text'] ?? '#')])->all();
    $legal = array_filter([__('Terms of Service') => $page('terms'), __('Privacy Policy') => $page('privacy'), __('Refund & Cancellation Policy') => $page('refunds')]);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#161a33">
    <title>{{ $pageTitle }}</title>
    @if ($desc)<meta name="description" content="{{ $desc }}">@endif
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $pageTitle }}">
    @if ($desc)<meta property="og:description" content="{{ $desc }}">@endif
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" href="{{ $favicon ? \Illuminate\Support\Facades\Storage::disk('public')->url($favicon) : asset('brand/icon.svg') }}">
    @if ($primary)<style>:root { --color-tomato-700: {{ $primary }}; --color-tomato: {{ $primary }}; }</style>@endif
    @if ($ga)<script async src="https://www.googletagmanager.com/gtag/js?id={{ $ga }}"></script><script>window.dataLayer = window.dataLayer || []; function gtag(){dataLayer.push(arguments);} gtag('js', new Date()); gtag('config', @js($ga));</script>@endif
    @if ($pixel)<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window, document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init', @js($pixel));fbq('track', 'PageView');</script>@endif
    @foreach ($jsonLd as $block)
        <script type="application/ld+json">{!! json_encode($block, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @endforeach
    {{-- One currency choice for pricing, the calculator and the footer switch, remembered on this device. --}}
    <script>
        document.addEventListener('alpine:init', () => {
            let saved = null;
            try { saved = localStorage.getItem('lp-currency'); } catch (e) {}
            const list = @json($currencies);
            Alpine.store('lp', {
                currency: list.includes(saved) ? saved : @json($defaultCurrency),
                set(code) { this.currency = code; try { localStorage.setItem('lp-currency', code); } catch (e) {} },
            });
        });
    </script>
    @vite(['resources/css/landing.css'])
    @livewireStyles
</head>
<body class="min-h-dvh antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 lp-btn lp-btn-primary">{{ __('Skip to content') }}</a>

    <header x-data="{ open: false }" class="sticky top-0 z-40 border-b border-line/70 bg-paper/90 backdrop-blur" @keydown.escape="open = false">
        <div class="lp-container flex h-16 items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="flex items-center gap-2 font-display text-xl font-extrabold" aria-label="{{ $app }}">
                @if ($logo)<img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($logo) }}" alt="" class="h-8 w-auto">@else
                <span class="grid size-8 place-items-center rounded-lg bg-tomato text-white" aria-hidden="true">
                    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M4 11h16a8 8 0 0 1-16 0Z"/><path d="M9 7c0-1.5 1-2.5 2.5-3M14 7c0-1.2.6-2 1.8-2.6"/></svg>
                </span>@endif
                {{ $app }}
            </a>
            <nav class="hidden items-center gap-7 font-semibold text-ink-soft md:flex" aria-label="{{ __('Main') }}">
                <a href="{{ $sectionBase }}#features" class="hover:text-ink">{{ __('Features') }}</a>
                <a href="{{ $sectionBase }}#templates" class="hover:text-ink">{{ __('Templates') }}</a>
                <a href="{{ $sectionBase }}#pricing" class="hover:text-ink">{{ __('Pricing') }}</a>
                <a href="{{ $sectionBase }}#faq" class="hover:text-ink">{{ __('FAQ') }}</a>
            </nav>
            <div class="flex items-center gap-1 sm:gap-2">
                @auth
                    <a href="{{ route('dashboard') }}" class="px-3 py-2 font-semibold">{{ __('Dashboard') }}</a>
                @else
                    <a href="{{ route('login') }}" class="px-3 py-2 font-semibold">{{ __('Log in') }}</a>
                @endauth
                <a href="{{ route('signup') }}" class="lp-btn lp-btn-primary !min-h-10 !px-4 text-sm">{{ __('Start free') }}</a>
                <button type="button" class="grid size-10 place-items-center rounded-full border border-line md:hidden" @click="open = !open" :aria-expanded="open.toString()" aria-controls="lp-menu" aria-label="{{ __('Menu') }}">
                    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
            </div>
        </div>
        <nav id="lp-menu" x-show="open" x-cloak x-transition.opacity class="border-t border-line bg-paper md:hidden" aria-label="{{ __('Main') }}">
            <div class="lp-container grid gap-1 py-3 font-semibold" @click="open = false">
                <a href="{{ $sectionBase }}#features" class="rounded-lg px-2 py-3">{{ __('Features') }}</a>
                <a href="{{ $sectionBase }}#templates" class="rounded-lg px-2 py-3">{{ __('Templates') }}</a>
                <a href="{{ $sectionBase }}#pricing" class="rounded-lg px-2 py-3">{{ __('Pricing') }}</a>
                <a href="{{ $sectionBase }}#faq" class="rounded-lg px-2 py-3">{{ __('FAQ') }}</a>
            </div>
        </nav>
    </header>

    <main id="main">{{ $slot }}</main>

    <footer class="bg-ink text-white/80">
        <div class="lp-container grid gap-10 py-14 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1fr_1.2fr]">
            <div>
                <p class="font-display text-2xl font-extrabold text-white">{{ $app }}</p>
                @if (! empty($f['subtitle']))<p class="mt-3 max-w-xs">{{ $f['subtitle'] }}</p>@endif
            </div>
            <nav aria-labelledby="ft-product">
                <p id="ft-product" class="font-semibold text-white">{{ __('Product') }}</p>
                <ul class="mt-3 grid gap-2 text-sm">
                    <li><a href="{{ $sectionBase }}#features" class="hover:text-white">{{ __('Features') }}</a></li>
                    <li><a href="{{ $sectionBase }}#templates" class="hover:text-white">{{ __('Templates') }}</a></li>
                    <li><a href="{{ $sectionBase }}#pricing" class="hover:text-white">{{ __('Pricing') }}</a></li>
                    <li><a href="{{ route('signup') }}" class="hover:text-white">{{ __('Start free trial') }}</a></li>
                </ul>
            </nav>
            <nav aria-labelledby="ft-company">
                <p id="ft-company" class="font-semibold text-white">{{ __('Company') }}</p>
                <ul class="mt-3 grid gap-2 text-sm">
                    @foreach ($company as $link)<li><a href="{{ $link['url'] }}" class="hover:text-white">{{ $link['label'] }}</a></li>@endforeach
                </ul>
            </nav>
            @if ($legal)
                <nav aria-labelledby="ft-legal">
                    <p id="ft-legal" class="font-semibold text-white">{{ __('Legal') }}</p>
                    <ul class="mt-3 grid gap-2 text-sm">
                        @foreach ($legal as $label => $url)<li><a href="{{ $url }}" class="hover:text-white">{{ $label }}</a></li>@endforeach
                    </ul>
                </nav>
            @endif
            <div>
                <p class="font-semibold text-white">{{ __('Contact') }}</p>
                <ul class="mt-3 grid gap-2 text-sm">
                    @if ($email)<li><a href="mailto:{{ $email }}" class="break-all hover:text-white">{{ $email }}</a></li>@endif
                    @foreach ($socials as $label => $href)<li><a href="{{ $href }}" rel="noopener" target="_blank" class="hover:text-white">{{ $label }}</a></li>@endforeach
                    @if (! $email && ! $socials && $page('contact'))<li><a href="{{ $page('contact') }}" class="hover:text-white">{{ __('Contact us') }}</a></li>@endif
                </ul>
            </div>
        </div>
        <div class="border-t border-white/10">
            <div class="lp-container flex flex-wrap items-center justify-between gap-4 py-5 text-sm">
                <p>© {{ now()->year }} {{ $settings->get('platform.legal_name') ?: $app }}</p>
                <div class="flex flex-wrap items-center gap-3" x-data>
                    @if (count($currencies) > 1)
                        <div class="inline-flex rounded-full border border-white/20 p-0.5" role="group" aria-label="{{ __('Currency') }}">
                            @foreach ($currencies as $cur)
                                <button type="button" class="min-h-8 rounded-full px-3 font-semibold" :class="$store.lp.currency === '{{ $cur }}' ? 'bg-white text-ink' : 'text-white/80'"
                                    :aria-pressed="($store.lp.currency === '{{ $cur }}').toString()" @click="$store.lp.set('{{ $cur }}')">{{ $cur }}</button>
                            @endforeach
                        </div>
                    @endif
                    <p>{{ __('Prices in :list', ['list' => implode('/', $currencies)]) }}</p>
                </div>
            </div>
        </div>
    </footer>
    @livewireScripts
</body>
</html>
