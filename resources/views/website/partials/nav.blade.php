{{-- Main navigation links, shared by every header. --}}
@php
    $links = array_filter([
        ['label' => __('Home'), 'url' => route('tenant.home'), 'active' => request()->routeIs('tenant.home')],
        ['label' => __('Menu'), 'url' => route('tenant.site.menu'), 'active' => request()->routeIs('tenant.site.menu', 'tenant.order', 'tenant.online-menu')],
        ['label' => __('About'), 'url' => route('tenant.site.about'), 'active' => request()->routeIs('tenant.site.about')],
        \App\Filament\Restaurant\RestaurantResource::moduleOn('reservations') ? ['label' => __('Reservations'), 'url' => route('tenant.site.reservations'), 'active' => request()->routeIs('tenant.site.reservations')] : null,
        ['label' => __('Blog'), 'url' => route('tenant.site.blog'), 'active' => request()->routeIs('tenant.site.blog', 'tenant.site.post')],
        ['label' => __('Contact'), 'url' => route('tenant.site.contact'), 'active' => request()->routeIs('tenant.site.contact')],
    ]);
    foreach (\App\Models\TenantPage::query()->where('is_published', true)->where('show_in_nav', true)->orderBy('sort')->limit(3)->get() as $page) {
        $links[] = ['label' => $page->title, 'url' => route('tenant.site.page', $page->slug), 'active' => request()->is('pages/'.$page->slug)];
    }
@endphp
@foreach ($links as $link)
    <a href="{{ $link['url'] }}" @if ($link['active']) aria-current="page" @endif class="{{ $class ?? '' }} {{ $link['active'] ? 'is-active' : '' }}">{{ $link['label'] }}</a>
@endforeach
