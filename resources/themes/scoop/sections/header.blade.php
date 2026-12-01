{{-- Scoop header: sits on the chocolate band above the hero, cream text, a dark "Reservation" button. --}}
@php($cartCount = (int) session('site.cart_count', 0))
<header x-data="{ open: false }" class="ws-header relative z-30">
    <div class="ws-container flex min-h-20 items-center justify-between gap-4 py-3">
        @include('website.partials.logo')
        <nav class="hidden items-center gap-7 font-medium lg:flex" aria-label="{{ __('Main') }}">
            @include('website.partials.nav', ['class' => 'ws-navlink'])
        </nav>
        <div class="flex items-center gap-2">
            <a href="{{ route('tenant.site.menu') }}" class="relative grid size-11 place-items-center rounded-full hover:bg-white/10" aria-label="{{ trans_choice('Cart, :n item|Cart, :n items', $cartCount, ['n' => $cartCount]) }}">
                <x-ui.icon name="shopping-bag" class="size-5" />
                @if ($cartCount > 0)<span class="absolute -end-0.5 -top-0.5 grid min-w-5 place-items-center rounded-full bg-[var(--ws-accent)] px-1 text-xs font-bold text-[var(--color-on-accent)]">{{ $cartCount }}</span>@endif
            </a>
            @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))
                <a href="{{ route('tenant.site.reservations') }}" class="ws-btn ws-scoop-reserve hidden sm:inline-flex">{{ __('Reservation') }}</a>
            @endif
            <button type="button" class="grid size-11 place-items-center rounded-full lg:hidden" @click="open = !open" :aria-expanded="open" aria-controls="ws-mobile-nav" aria-label="{{ __('Menu') }}"><x-ui.icon name="menu" class="size-6" /></button>
        </div>
    </div>
    <nav id="ws-mobile-nav" x-show="open" x-cloak x-transition @keydown.escape.window="open = false" class="border-t border-white/15 lg:hidden" aria-label="{{ __('Main') }}">
        <div class="ws-container grid gap-1 py-3 font-semibold">@include('website.partials.nav', ['class' => 'rounded-lg px-3 py-3 hover:bg-white/10'])</div>
    </nav>
</header>
