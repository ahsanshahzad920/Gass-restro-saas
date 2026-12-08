@php
    $metaTitle = ($fullTitle ?? null) ?: trim(($pageTitle ?? null) ? $pageTitle.' | '.tenant()->name : ($website->setting('seo_title', $site) ?? tenant()->name));
    // Every page has a description: the page's own, the restaurant's SEO text, its tagline, or a sensible default.
    $metaDescription = ($pageDescription ?? null) ?: ($website->setting('seo_description', $site) ?? ($site->tagline ?: __(':name: menu, online ordering and table booking.', ['name' => tenant()->name])));
    $favicon = $site->getFirstMediaUrl('favicon');
@endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="{{ $website->branding($theme, $site)['primary'] }}">
<title>{{ $metaTitle }}</title>
<meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags((string) $metaDescription), 160) }}">
<link rel="canonical" href="{{ $canonical ?? url()->current() }}">
<meta property="og:type" content="{{ $ogType ?? 'website' }}">
<meta property="og:site_name" content="{{ tenant()->name }}">
<meta property="og:title" content="{{ $metaTitle }}">
<meta property="og:description" content="{{ \Illuminate\Support\Str::limit(strip_tags((string) $metaDescription), 200) }}">
<meta property="og:url" content="{{ $canonical ?? url()->current() }}">
@php
    $previewImage = ($ogImage ?? null) ?: app(\App\Support\Website\Seo::class)->image();
@endphp
@if ($previewImage)
    <meta property="og:image" content="{{ $previewImage }}">
    <meta name="twitter:image" content="{{ $previewImage }}">
@endif
<meta name="twitter:card" content="summary_large_image">
{{-- Unpublished site: still open to everyone with the link, but no page (menu and ordering included) is indexed. --}}
@if ($website->previewing() || ! $site->is_published || request()->routeIs('tenant.site.checkout', 'tenant.site.order'))
    <meta name="robots" content="noindex">
@endif
<link rel="icon" href="{{ $favicon ?: asset('brand/icon.svg') }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="{{ $website->fontsHref($theme, $site) }}">
@vite(['resources/css/app.css', ...$theme->assets()])
<style>{!! $website->css($theme, $site) !!}</style>
@stack('website-head')
{{-- Restaurant / LocalBusiness on every page; the full Menu on the home and menu pages. --}}
<script type="application/ld+json">{!! json_encode($jsonLd ?? app(\App\Support\Website\Seo::class)->restaurant(request()->routeIs('tenant.site.menu', 'tenant.online-menu')), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
