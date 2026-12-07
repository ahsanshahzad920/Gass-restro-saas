@php($cart = app(\App\Support\Website\SiteCart::class))
<header x-data="{ open: false }" class="ws-header ws-glass ws-dessert-header">
    <div class="ws-container flex min-h-18 items-center justify-between gap-4 py-2">
        @include('website.partials.logo')
        <nav class="hidden items-center gap-6 font-semibold lg:flex" aria-label="{{ __('Main') }}">@include('website.partials.nav', ['class' => 'ws-navlink'])</nav>
        <div class="flex items-center gap-2">
            \@include('website.partials.mode-switch', ['class' => 'hidden md:inline-flex'])
            <a href="{{ route('tenant.site.menu') }}" class="ws-cart-pill" data-cart-target aria-label="{{ __('Cart') }}"><x-ui.icon name="shopping-bag" class="size-5" /><span data-cart-count>{{ $cart->count() }}</span></a>
            <a href="{{ route('tenant.site.menu') }}" class="ws-btn ws-btn-solid hidden sm:inline-flex">{{ __('Order') }}</a>
            <button type="button" class="grid size-11 place-items-center rounded-full lg:hidden" @click="open = !open" :aria-expanded="open.toString()" aria-controls="ws-mobile-nav" aria-label="{{ __('Menu') }}"><x-ui.icon name="menu" class="size-6" /></button>
        </div>
    </div>
    <nav id="ws-mobile-nav" x-show="open" x-cloak x-transition @keydown.escape.window="open = false" class="lg:hidden" aria-label="{{ __('Main') }}">
        <div class="ws-container grid gap-1 pb-4 font-semibold">@include('website.partials.nav', ['class' => 'rounded-2xl px-3 py-3 hover:bg-white/60'])</div>
    </nav>
</header>
