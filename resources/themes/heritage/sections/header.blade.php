<header x-data="{ open: false }" class="ws-header ws-heritage-header" data-scroll-header>
    <div class="ws-container flex min-h-20 items-center justify-between gap-4">
        @include('website.partials.logo')
        <nav class="hidden items-center gap-7 font-medium lg:flex" aria-label="{{ __('Main') }}">@include('website.partials.nav', ['class' => 'ws-navlink'])</nav>
        <div class="flex items-center gap-3">
            @include('website.partials.open-badge', ['class' => 'hidden md:inline-flex'])
            <a href="{{ route('tenant.site.menu') }}" class="ws-btn ws-btn-solid hidden sm:inline-flex">{{ __('Order online') }}</a>
            <button type="button" class="grid size-11 place-items-center rounded-full bg-white/80 shadow lg:hidden" @click="open = !open" :aria-expanded="open.toString()" aria-controls="ws-mobile-nav" aria-label="{{ __('Menu') }}"><x-ui.icon name="menu" class="size-6" /></button>
        </div>
    </div>
    <nav id="ws-mobile-nav" x-show="open" x-cloak x-transition @keydown.escape.window="open = false" class="ws-mobile-nav lg:hidden" aria-label="{{ __('Main') }}">
        <div class="ws-container grid gap-1 py-3 font-semibold">@include('website.partials.nav', ['class' => 'rounded-xl px-3 py-3 hover:bg-black/5'])
            <a href="{{ route('tenant.site.menu') }}" class="ws-btn ws-btn-solid mt-2">{{ __('Order online') }}</a></div>
    </nav>
</header>
