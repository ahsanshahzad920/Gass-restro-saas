@php
    $cart = app(\App\Support\Website\SiteCart::class);
    $home = request()->routeIs('tenant.home');
    $pages = \App\Models\TenantPage::query()->where('is_published', true)->orderBy('sort')->get(['slug', 'title']);
    $links = [
        ['label' => __('Home'), 'url' => route('tenant.home'), 'active' => $home],
        ['label' => __('Menu'), 'url' => route('tenant.site.menu'), 'active' => request()->routeIs('tenant.site.menu', 'tenant.online-menu', 'tenant.order')],
        ['label' => __('Items'), 'url' => route('tenant.home').'#featured', 'active' => false],
        ['label' => __('Cart'), 'url' => route('tenant.site.menu').'#cart', 'active' => false],
        ['label' => __('Checkout'), 'url' => route('tenant.site.menu').'#checkout', 'active' => false],
    ];
    $more = array_filter([
        ['label' => __('About'), 'url' => route('tenant.site.about')],
        \App\Filament\Restaurant\RestaurantResource::moduleOn('reservations') ? ['label' => __('Reservations'), 'url' => route('tenant.site.reservations')] : null,
        ['label' => __('Gallery'), 'url' => route('tenant.site.gallery')],
        ['label' => __('Team'), 'url' => route('tenant.site.team')],
        ['label' => __('FAQ'), 'url' => route('tenant.site.faq')],
    ]);
    foreach ($pages as $page) {
        $more[] = ['label' => $page->title, 'url' => route('tenant.site.page', $page->slug)];
    }
    $tail = [
        ['label' => __('Blog'), 'url' => route('tenant.site.blog'), 'active' => request()->routeIs('tenant.site.blog', 'tenant.site.post')],
        ['label' => __('Contact'), 'url' => route('tenant.site.contact'), 'active' => request()->routeIs('tenant.site.contact')],
    ];
@endphp
<header x-data="{ open: false, scrolled: false }" @scroll.window.passive="scrolled = scrollY > 8" :class="scrolled && 'is-scrolled'" class="hx-header">
    <div class="hx-container flex h-20 items-center justify-between gap-4">
        @include('website.partials.logo')
        <nav class="hx-nav hidden xl:flex" aria-label="{{ __('Main') }}">
            @foreach ($links as $l)<a href="{{ $l['url'] }}" @class(['hx-navlink', 'is-active' => $l['active']]) @if ($l['active']) aria-current="page" @endif>{{ $l['label'] }}</a>@endforeach
            <div class="relative" x-data="{ more: false }" @keydown.escape="more = false" @click.outside="more = false">
                <button type="button" class="hx-navlink inline-flex items-center gap-1" @click="more = !more" :aria-expanded="more.toString()" aria-haspopup="true">{{ __('Pages') }}<x-ui.icon name="chevron-down" class="size-4" /></button>
                <ul x-show="more" x-cloak x-transition class="hx-dropdown">@foreach ($more as $m)<li><a href="{{ $m['url'] }}">{{ $m['label'] }}</a></li>@endforeach</ul>
            </div>
            @foreach ($tail as $l)<a href="{{ $l['url'] }}" @class(['hx-navlink', 'is-active' => $l['active']]) @if ($l['active']) aria-current="page" @endif>{{ $l['label'] }}</a>@endforeach
        </nav>
        <div class="flex items-center gap-2">
            <a href="{{ route('tenant.site.menu') }}" class="hx-icon-btn relative" data-cart-target aria-label="{{ __('Cart') }}"><x-ui.icon name="shopping-bag" class="size-5" /><span class="hx-badge" data-cart-count>{{ $cart->count() }}</span></a>
            <a href="{{ auth('customer')->check() ? route('tenant.account') : route('tenant.login') }}" class="hx-icon-btn hidden sm:grid" aria-label="{{ __('Notifications') }}"><x-ui.icon name="bell" class="size-5" /></a>
            <div class="hidden lg:block">@include('theme-heritage::partials.mode', ['style' => 'pills', 'class' => 'hx-head-full'])@include('theme-heritage::partials.mode', ['style' => 'drop', 'class' => 'hx-head-compact'])</div>
            @include('website.partials.open-badge', ['class' => 'hidden 2xl:inline-flex'])
            @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))<a href="{{ route('tenant.site.reservations') }}" class="hx-pill hidden lg:inline-flex">{{ __('Reservation') }}</a>@endif
            <button type="button" class="hx-icon-btn xl:hidden" @click="open = true" :aria-expanded="open.toString()" aria-controls="hx-drawer" aria-label="{{ __('Open menu') }}"><x-ui.icon name="menu" class="size-6" /></button>
        </div>
    </div>
    {{-- Mobile drawer --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-50 xl:hidden" @keydown.escape.window="open = false">
        <div class="absolute inset-0 bg-black/40" @click="open = false" x-transition.opacity></div>
        <nav id="hx-drawer" class="hx-drawer" aria-label="{{ __('Main') }}" x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-full">
            <div class="flex items-center justify-between">@include('website.partials.logo')<button type="button" class="hx-icon-btn" @click="open = false" aria-label="{{ __('Close menu') }}"><x-ui.icon name="x" class="size-6" /></button></div>
            <div class="mt-4">@include('website.partials.open-badge')</div>
            <ul class="mt-4 grid gap-1">
                @foreach ([...$links, ...$more, ...$tail] as $l)<li><a href="{{ $l['url'] }}" class="hx-drawer-link" @click="open = false">{{ $l['label'] }}</a></li>@endforeach
            </ul>
            @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))<a href="{{ route('tenant.site.reservations') }}" class="hx-btn mt-6 w-full">{{ __('Reservation') }}</a>@endif
        </nav>
    </div>
</header>
