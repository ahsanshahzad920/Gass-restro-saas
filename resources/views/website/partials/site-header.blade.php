{{-- The one restaurant header for every theme and every page: brand, main nav (+ Pages dropdown), language,
     account, cart with count, and a primary pill (Reservation, or Order now without reservations). Sticky with
     a soft blur once the page scrolls; a slide-in drawer on phones (the cart icon stays visible). Theme tokens only. --}}
@php
    $cartCount = app(\App\Support\Website\SiteCart::class)->count();
    $reservations = \App\Filament\Restaurant\RestaurantResource::moduleOn('reservations');
    $is = fn (string ...$names): bool => request()->routeIs(...$names);
    $links = array_values(array_filter([
        ['label' => __('Home'), 'url' => route('tenant.home'), 'active' => $is('tenant.home')],
        ['label' => __('Menu'), 'url' => route('tenant.site.menu'), 'active' => $is('tenant.site.menu', 'tenant.online-menu', 'tenant.order')],
        $reservations ? ['label' => __('Reservations'), 'url' => route('tenant.site.reservations'), 'active' => $is('tenant.site.reservations')] : null,
        ['label' => __('About'), 'url' => route('tenant.site.about'), 'active' => $is('tenant.site.about')],
        ['label' => __('Blog'), 'url' => route('tenant.site.blog'), 'active' => $is('tenant.site.blog', 'tenant.site.post')],
        // Events: shown only when the "Tonight at …" line-up has entries; links to that section on the home page.
        \App\Support\Website\SectionItems::for('events', $site ?? null) !== [] ? ['label' => __('Events'), 'url' => route('tenant.home').'#tonight', 'active' => false] : null,
        ['label' => __('Contact'), 'url' => route('tenant.site.contact'), 'active' => $is('tenant.site.contact')],
    ]));
    // "Pages": the other website pages and the owner's own pages marked for the menu.
    $pages = [
        ['label' => __('Gallery'), 'url' => route('tenant.site.gallery'), 'active' => $is('tenant.site.gallery')],
        ['label' => __('Our team'), 'url' => route('tenant.site.team'), 'active' => $is('tenant.site.team')],
        ['label' => __('FAQ'), 'url' => route('tenant.site.faq'), 'active' => $is('tenant.site.faq')],
    ];
    foreach (\App\Models\TenantPage::query()->where('is_published', true)->where('show_in_nav', true)->orderBy('sort')->get(['slug', 'title']) as $p) {
        $pages[] = ['label' => $p->title, 'url' => route('tenant.site.page', $p->slug), 'active' => request()->is('pages/'.$p->slug)];
    }
    $pagesActive = collect($pages)->contains('active', true);
    $languages = \App\Filament\Restaurant\Concerns\Translatable::switcherLanguages();
    $names = ['en' => 'English', 'ar' => 'العربية', 'ur' => 'اردو', 'fr' => 'Français', 'es' => 'Español', 'de' => 'Deutsch'];
    $locale = app()->getLocale();
    $cta = $reservations ? ['label' => __('Reservation'), 'url' => route('tenant.site.reservations')] : ['label' => __('Order now'), 'url' => route('tenant.site.menu')];
    $account = auth('customer')->check() ? route('tenant.account') : route('tenant.login');
@endphp
<header class="sh" x-data="{ open: false, scrolled: false }" x-init="scrolled = scrollY > 8" x-on:scroll.window.passive="scrolled = scrollY > 8"
        :class="scrolled && 'is-scrolled'" x-on:keydown.escape.window="open = false">
    <div class="ws-container sh-row">
        <a href="{{ route('tenant.home') }}" class="sh-brand" aria-label="{{ tenant()->name }} – {{ __('Home') }}">
            @if ($logo = $site->getFirstMediaUrl('logo'))
                {{-- A logo already carries the brand, so we don't repeat the name as text next to it; it
                     stays available to screen readers and search engines, just not shown twice. --}}
                <img src="{{ $logo }}" alt="{{ tenant()->name }}" class="sh-logo" width="44" height="44">
                <span class="sh-name sr-only">{{ tenant()->name }}</span>
            @else
                <span class="sh-mono" aria-hidden="true">{{ mb_strtoupper(mb_substr(tenant()->name, 0, 1)) }}</span>
                <span class="sh-name">{{ tenant()->name }}</span>
            @endif
        </a>

        <nav class="sh-nav" aria-label="{{ __('Main') }}">
            @foreach ($links as $l)
                <a href="{{ $l['url'] }}" @class(['sh-link', 'is-active' => $l['active']]) @if ($l['active']) aria-current="page" @endif>{{ $l['label'] }}</a>
            @endforeach
            <div class="sh-drop" x-data="{ o: false }" x-on:click.outside="o = false" x-on:keydown.escape="o = false">
                <button type="button" @class(['sh-link', 'is-active' => $pagesActive]) x-on:click="o = !o" :aria-expanded="o.toString()" aria-haspopup="true">{{ __('Pages') }}<x-ui.icon name="chevron-down" class="size-4" /></button>
                <div class="sh-menu" x-show="o" x-cloak x-transition.opacity>
                    @foreach ($pages as $p)<a href="{{ $p['url'] }}" @if ($p['active']) aria-current="page" @endif>{{ $p['label'] }}</a>@endforeach
                </div>
            </div>
        </nav>

        <div class="sh-actions">
            @if (count($languages) > 1)
                <div class="sh-drop sh-lang" x-data="{ o: false }" x-on:click.outside="o = false" x-on:keydown.escape="o = false">
                    <button type="button" class="sh-icon-text" x-on:click="o = !o" :aria-expanded="o.toString()" aria-haspopup="true" aria-label="{{ __('Language') }}">
                        <x-ui.icon name="globe" class="size-5" /><span>{{ $names[$locale] ?? strtoupper($locale) }}</span><x-ui.icon name="chevron-down" class="size-4" />
                    </button>
                    <div class="sh-menu sh-menu-end" x-show="o" x-cloak x-transition.opacity>
                        @foreach ($languages as $code)<a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" lang="{{ $code }}" @if ($code === $locale) aria-current="true" @endif>{{ $names[$code] ?? strtoupper($code) }}</a>@endforeach
                    </div>
                </div>
            @endif
            <a href="{{ $account }}" class="sh-icon" aria-label="{{ auth('customer')->check() ? __('My account') : __('Sign in') }}"><x-ui.icon name="user" class="size-5" /></a>
            <a href="{{ route('tenant.site.menu') }}#cart" class="sh-icon sh-cart" data-cart-target aria-label="{{ trans_choice('Cart, :n item|Cart, :n items', $cartCount, ['n' => $cartCount]) }}">
                <x-ui.icon name="shopping-cart" class="size-5" />
                <span class="sh-badge" data-cart-count @if ($cartCount === 0) hidden @endif>{{ $cartCount }}</span>
            </a>
            <a href="{{ $cta['url'] }}" class="sh-cta">{{ $cta['label'] }}</a>
            <button type="button" class="sh-icon sh-burger" x-on:click="open = true" :aria-expanded="open.toString()" aria-controls="sh-drawer" aria-label="{{ __('Open menu') }}"><x-ui.icon name="menu" class="size-6" /></button>
        </div>
    </div>

    {{-- Phones and tablets: slide-in drawer with the same links. --}}
    <div class="sh-scrim" x-show="open" x-cloak x-transition.opacity x-on:click="open = false"></div>
    <div id="sh-drawer" class="sh-drawer" x-show="open" x-cloak x-transition:enter-start="is-off" x-transition:leave-end="is-off" x-trap.noscroll="open" role="dialog" aria-modal="true" aria-label="{{ __('Menu') }}">
        <div class="sh-drawer-head">
            <span class="sh-name">{{ tenant()->name }}</span>
            <button type="button" class="sh-icon" x-on:click="open = false" aria-label="{{ __('Close menu') }}"><x-ui.icon name="x" class="size-6" /></button>
        </div>
        <nav class="sh-drawer-nav" aria-label="{{ __('Main') }}">
            @foreach ([...$links, ...$pages] as $l)
                <a href="{{ $l['url'] }}" @class(['is-active' => $l['active']]) @if ($l['active']) aria-current="page" @endif>{{ $l['label'] }}</a>
            @endforeach
        </nav>
        @if (count($languages) > 1)
            <div class="sh-drawer-langs">@foreach ($languages as $code)<a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" lang="{{ $code }}" @class(['is-active' => $code === $locale])>{{ $names[$code] ?? strtoupper($code) }}</a>@endforeach</div>
        @endif
        <a href="{{ $cta['url'] }}" class="sh-cta sh-cta-wide">{{ $cta['label'] }}</a>
    </div>
</header>
