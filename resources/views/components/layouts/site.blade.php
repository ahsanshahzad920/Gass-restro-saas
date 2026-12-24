@props(['title' => null, 'narrow' => false, 'description' => null, 'canonical' => null, 'fullTitle' => null])
@php($websiteService = app(\App\Support\Website\Website::class))
@php($siteModel = tenant() !== null ? $websiteService->site() : null)
@if ($siteModel !== null)
    {{-- Every restaurant page (menu, checkout, sign-in, account) wears the active theme: one header, footer and set of tokens. --}}
    @php($activeTheme = $websiteService->theme($siteModel))
    {!! view($activeTheme->view('layouts.app'), [
        'site' => $siteModel, 'theme' => $activeTheme, 'website' => $websiteService, 'catalog' => app(\App\Support\Website\Catalog::class), 'pageTitle' => $title,
        'pageDescription' => $description, 'canonical' => $canonical, 'fullTitle' => $fullTitle,
        'slot' => new \Illuminate\Support\HtmlString(view('website.partials.site-slot', ['inner' => $slot, 'narrow' => $narrow])->render()),
    ])->render() !!}
@else
<x-layouts.base :title="$title" :brand="tenant()->name" :full-title="$fullTitle">
    <x-slot:theme><style>{!! \App\Support\Design\SiteTheme::for(tenant())->css() !!}</style></x-slot:theme>
    <x-slot:head>
        <meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags((string) ($description ?? __(':name: menu, online ordering and table booking.', ['name' => tenant()->name]))), 160) }}">
        <link rel="canonical" href="{{ $canonical ?? url()->current() }}">
    </x-slot:head>
    <header class="border-b border-line bg-card">
        <div class="mx-auto flex max-w-4xl items-center justify-between gap-4 px-4 py-4">
            <a href="{{ route('tenant.home') }}" class="truncate font-display text-xl font-extrabold">{{ tenant()->name }}</a>
            <div class="flex shrink-0 items-center gap-2">
                @php($staffPort = config('dinein.port'))
                <a href="{{ config('dinein.scheme').'://'.config('dinein.central_domain').($staffPort ? ':'.$staffPort : '').'/login' }}" class="btn btn-quiet">{{ __('Staff login') }}</a>
                <a href="{{ auth('customer')->check() ? route('tenant.account') : route('tenant.login') }}" class="btn btn-quiet">{{ auth('customer')->check() ? __('My account') : __('Sign in') }}</a>
            </div>
        </div>
    </header>
    <main id="main" class="mx-auto {{ $narrow ? 'max-w-md' : 'max-w-4xl' }} px-4 py-10">
        <x-notice />
        {{ $slot }}
    </main>
</x-layouts.base>
@endif
