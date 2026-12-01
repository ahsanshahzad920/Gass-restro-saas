@php($cart = app(\App\Support\Website\SiteCart::class))
<header x-data="{ open: false, mode: 'pickup' }" class="ws-header ws-ff-header">
    <div class="ws-container flex min-h-18 items-center justify-between gap-3 py-2">
        @include('website.partials.logo')
        <div class="ws-mode-toggle hidden md:inline-flex" role="group" aria-label="{{ __('Pickup or delivery') }}">
            <button type="button" class="ws-mode-btn" :class="mode === 'pickup' && 'is-active'" :aria-pressed="(mode === 'pickup').toString()" @click="mode = 'pickup'">{{ __('Pickup') }}</button>
            <button type="button" class="ws-mode-btn" :class="mode === 'delivery' && 'is-active'" :aria-pressed="(mode === 'delivery').toString()" @click="mode = 'delivery'; $nextTick(() => document.getElementById('menu')?.scrollIntoView())">{{ __('Delivery') }}</button>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('tenant.site.menu') }}" class="ws-ff-cart" data-cart-target aria-label="{{ __('Cart') }}"><x-ui.icon name="shopping-bag" class="size-5" /><span data-cart-count>{{ $cart->count() }}</span><span class="hidden sm:inline" data-cart-total>{{ \App\Support\Money\MoneyFormat::for(tenant())->format($cart->total()) }}</span></a>
            <a href="#menu" class="ws-btn ws-btn-solid hidden sm:inline-flex">{{ __('Order now') }}</a>
            <button type="button" class="grid size-11 place-items-center lg:hidden" @click="open = !open" :aria-expanded="open.toString()" aria-controls="ws-mobile-nav" aria-label="{{ __('Menu') }}"><x-ui.icon name="menu" class="size-6" /></button>
        </div>
    </div>
    <nav id="ws-mobile-nav" x-show="open" x-cloak x-transition @keydown.escape.window="open = false" aria-label="{{ __('Main') }}">
        <div class="ws-container grid gap-1 pb-4 font-bold uppercase">@include('website.partials.nav', ['class' => 'px-3 py-3 hover:bg-white/10'])</div>
    </nav>
</header>
