@props(['title' => null, 'description' => null, 'settings', 'pages' => collect(), 'footer' => null, 'jsonLd' => []])
@php
    $app = config('app.name');
    $pageTitle = $title ? $title.' | '.$app : ($settings->get('landing.seo_title') ?: $app.' · '.__('Restaurant ordering, POS and websites'));
    $desc = $description ?: $settings->get('landing.seo_description');
    $socials = array_filter(['Instagram' => $settings->get('landing.social_instagram'), 'Facebook' => $settings->get('landing.social_facebook'), 'LinkedIn' => $settings->get('landing.social_linkedin')]);
    $f = $footer?->content ?? [];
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
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" href="{{ asset('brand/icon.svg') }}" type="image/svg+xml">
    @foreach ($jsonLd as $block)
        <script type="application/ld+json">{!! json_encode($block, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @endforeach
    @vite(['resources/css/landing.css'])
    @livewireStyles
</head>
<body class="min-h-dvh antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 lp-btn lp-btn-primary">{{ __('Skip to content') }}</a>

    <header x-data="{ open: false }" class="sticky top-0 z-40 border-b border-line/70 bg-paper/90 backdrop-blur" @keydown.escape="open = false">
        <div class="lp-container flex h-16 items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="flex items-center gap-2 font-display text-xl font-extrabold" aria-label="{{ $app }}">
                <span class="grid size-8 place-items-center rounded-lg bg-tomato text-white" aria-hidden="true">
                    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M4 11h16a8 8 0 0 1-16 0Z"/><path d="M9 7c0-1.5 1-2.5 2.5-3M14 7c0-1.2.6-2 1.8-2.6"/></svg>
                </span>
                {{ $app }}
            </a>
            <nav class="hidden items-center gap-7 font-semibold text-ink-soft md:flex" aria-label="{{ __('Main') }}">
                <a href="{{ route('home') }}#features" class="hover:text-ink">{{ __('Features') }}</a>
                <a href="{{ route('home') }}#templates" class="hover:text-ink">{{ __('Templates') }}</a>
                <a href="{{ route('home') }}#pricing" class="hover:text-ink">{{ __('Pricing') }}</a>
                <a href="{{ route('home') }}#faq" class="hover:text-ink">{{ __('FAQ') }}</a>
            </nav>
            <div class="flex items-center gap-2">
                <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="hidden px-3 py-2 font-semibold sm:inline">{{ auth()->check() ? __('Dashboard') : __('Sign in') }}</a>
                <a href="{{ route('signup') }}" class="lp-btn lp-btn-primary !min-h-10 !px-4 text-sm">{{ __('Start free') }}</a>
                <button type="button" class="grid size-10 place-items-center rounded-full border border-line md:hidden" @click="open = !open" :aria-expanded="open.toString()" aria-controls="lp-menu" aria-label="{{ __('Menu') }}">
                    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
            </div>
        </div>
        <nav id="lp-menu" x-show="open" x-cloak x-transition.opacity class="border-t border-line bg-paper md:hidden" aria-label="{{ __('Main') }}">
            <div class="lp-container grid gap-1 py-3 font-semibold" @click="open = false">
                <a href="{{ route('home') }}#features" class="rounded-lg px-2 py-3">{{ __('Features') }}</a>
                <a href="{{ route('home') }}#templates" class="rounded-lg px-2 py-3">{{ __('Templates') }}</a>
                <a href="{{ route('home') }}#pricing" class="rounded-lg px-2 py-3">{{ __('Pricing') }}</a>
                <a href="{{ route('home') }}#faq" class="rounded-lg px-2 py-3">{{ __('FAQ') }}</a>
                <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="rounded-lg px-2 py-3">{{ auth()->check() ? __('Dashboard') : __('Sign in') }}</a>
            </div>
        </nav>
    </header>

    <main id="main">{{ $slot }}</main>

    <footer class="bg-ink text-white/80">
        <div class="lp-container grid gap-10 py-14 md:grid-cols-[1.4fr_1fr_1fr]">
            <div>
                <p class="font-display text-2xl font-extrabold text-white">{{ $app }}</p>
                @if (! empty($f['subtitle']))<p class="mt-3 max-w-sm">{{ $f['subtitle'] }}</p>@endif
                @if ($socials)
                    <ul class="mt-5 flex flex-wrap gap-4 text-sm">
                        @foreach ($socials as $label => $href)<li><a href="{{ $href }}" rel="noopener" target="_blank" class="underline-offset-4 hover:text-white hover:underline">{{ $label }}</a></li>@endforeach
                    </ul>
                @endif
            </div>
            <nav aria-label="{{ __('Product') }}">
                <p class="font-semibold text-white">{{ __('Product') }}</p>
                <ul class="mt-3 grid gap-2 text-sm">
                    <li><a href="{{ route('home') }}#features" class="hover:text-white">{{ __('Features') }}</a></li>
                    <li><a href="{{ route('home') }}#pricing" class="hover:text-white">{{ __('Pricing') }}</a></li>
                    <li><a href="{{ route('signup') }}" class="hover:text-white">{{ __('Start free trial') }}</a></li>
                    <li><a href="{{ route('blog') }}" class="hover:text-white">{{ __('Blog') }}</a></li>
                </ul>
            </nav>
            <nav aria-label="{{ __('Company') }}">
                <p class="font-semibold text-white">{{ __('Company') }}</p>
                <ul class="mt-3 grid gap-2 text-sm">
                    @foreach ($f['items'] ?? [] as $link)<li><a href="{{ $link['text'] ?? '#' }}" class="hover:text-white">{{ $link['title'] }}</a></li>@endforeach
                    @foreach ($pages as $page)<li><a href="{{ route('page', $page->slug) }}" class="hover:text-white">{{ $page->title }}</a></li>@endforeach
                    @if ($settings->get('platform.support_email'))<li><a href="mailto:{{ $settings->get('platform.support_email') }}" class="hover:text-white">{{ $settings->get('platform.support_email') }}</a></li>@endif
                </ul>
            </nav>
        </div>
        <div class="border-t border-white/10">
            <p class="lp-container py-5 text-sm">© {{ now()->year }} {{ $settings->get('platform.legal_name') ?: $app }}</p>
        </div>
    </footer>
    @livewireScripts
</body>
</html>
