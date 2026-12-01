@props(['title' => null, 'narrow' => false])
@php($websiteService = app(\App\Support\Website\Website::class))
@php($siteModel = tenant() !== null ? $websiteService->site() : null)
@if ($siteModel?->is_published)
    {{-- Website on: ordering, sign-in and account pages wear the active theme. --}}
    @php($activeTheme = $websiteService->theme($siteModel))
    {!! view($activeTheme->view('layouts.app'), [
        'site' => $siteModel, 'theme' => $activeTheme, 'website' => $websiteService, 'catalog' => app(\App\Support\Website\Catalog::class), 'pageTitle' => $title,
        'slot' => new \Illuminate\Support\HtmlString(view('website.partials.site-slot', ['inner' => $slot, 'narrow' => $narrow])->render()),
    ])->render() !!}
@else
<x-layouts.base :title="$title" :brand="tenant()->name">
    <x-slot:theme><style>{!! \App\Support\Design\SiteTheme::for(tenant())->css() !!}</style></x-slot:theme>
    <header class="border-b border-line bg-card">
        <div class="mx-auto flex max-w-4xl items-center justify-between gap-4 px-4 py-4">
            <a href="{{ route('tenant.home') }}" class="truncate font-display text-xl font-extrabold">{{ tenant()->name }}</a>
            <a href="{{ auth('customer')->check() ? route('tenant.account') : route('tenant.login') }}" class="btn btn-quiet shrink-0">{{ auth('customer')->check() ? __('My account') : __('Sign in') }}</a>
        </div>
    </header>
    <main id="main" class="mx-auto {{ $narrow ? 'max-w-md' : 'max-w-4xl' }} px-4 py-10">
        <x-notice />
        {{ $slot }}
    </main>
</x-layouts.base>
@endif
