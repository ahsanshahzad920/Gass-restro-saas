@php($cartCount = (int) session('site.cart_count', 0))
<header x-data="{ open: false }" class="ws-header sticky top-0 z-30">
    <div class="ws-container flex min-h-18 items-center justify-between gap-4 py-3">
        @include('website.partials.logo')
        <nav class="ws-nav hidden items-center gap-6 font-semibold lg:flex" aria-label="{{ __('Main') }}">
            @include('website.partials.nav', ['class' => 'ws-navlink'])
        </nav>
        <div class="flex items-center gap-2">
            <a href="{{ route('tenant.site.menu') }}" class="relative grid size-11 place-items-center rounded-full hover:bg-black/5" aria-label="{{ trans_choice('Cart, :n item|Cart, :n items', $cartCount, ['n' => $cartCount]) }}">
                <x-ui.icon name="shopping-bag" class="size-5" />
                @if ($cartCount > 0)<span class="absolute -end-0.5 -top-0.5 grid min-w-5 place-items-center rounded-full bg-[var(--color-accent)] px-1 text-xs font-bold text-[var(--color-on-accent)]">{{ $cartCount }}</span>@endif
            </a>
            @if (($theme->variants['header'] ?? '') === 'bell')
                <a href="{{ auth('customer')->check() ? route('tenant.account') : route('tenant.login') }}" class="grid size-11 place-items-center rounded-full hover:bg-black/5" aria-label="{{ __('Notifications') }}"><x-ui.icon name="bell" class="size-5" /></a>
            @endif
            @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))
                <a href="{{ route('tenant.site.reservations') }}" class="ws-btn ws-btn-solid hidden sm:inline-flex">{{ __('Reservation') }}</a>
            @endif
            <button type="button" class="grid size-11 place-items-center rounded-full lg:hidden" @click="open = !open" :aria-expanded="open" aria-controls="ws-mobile-nav" aria-label="{{ __('Menu') }}"><x-ui.icon name="menu" class="size-6" /></button>
        </div>
    </div>
    <nav id="ws-mobile-nav" x-show="open" x-cloak x-transition @keydown.escape.window="open = false" class="ws-mobile-nav border-t border-black/10 lg:hidden" aria-label="{{ __('Main') }}">
        <div class="ws-container grid gap-1 py-3 font-semibold">@include('website.partials.nav', ['class' => 'rounded-lg px-3 py-3 hover:bg-black/5'])</div>
    </nav>
</header>
