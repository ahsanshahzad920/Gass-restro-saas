@php
    use App\Support\Navigation\SidebarModules;
    use Filament\Support\Facades\FilamentView;
    use Filament\View\PanelsRenderHook;

    ['modules' => $rpModules, 'activeModule' => $rpActive] = SidebarModules::build();

    $hasTenantMenu = filament()->hasTenancy() && filament()->hasTenantMenu();
    $homeUrl = filament()->getHomeUrl();
    // The platform panel uses the topbar's native global search; the restaurant panel uses the
    // in-panel command palette. Only show the "Find or go to" button where the palette exists.
    $hasPalette = filament()->getId() !== 'platform';

    // Single-item modules navigate straight from the rail.
    // A module with a single item navigates straight from its rail icon. Return [url, newTab] so an
    // external link (e.g. "View website") opens in a new tab instead of leaving the POS/back office.
    $singleItem = function (array $m): ?array {
        if (($m['itemCount'] ?? 0) !== 1) {
            return null;
        }
        foreach ($m['entries'] as $e) {
            if ($e['type'] === 'item') {
                return $e;
            }
        }
        return null;
    };
    $singleUrl = fn (array $m): ?string => $singleItem($m)['url'] ?? null;
@endphp

<div>
    {{-- format-ignore-start --}}
    <div
        x-data="rpSidebar({ active: @js($rpActive) })"
        x-bind:class="{ 'fi-sidebar-open': $store.sidebar.isOpen }"
        x-bind:inert="! $store.sidebar.isOpen && $store.sidebar.isOpenMobile === false && window.matchMedia('(max-width: 1023px)').matches"
        x-on:keydown.escape.document="$store.sidebar.closeMobile?.()"
        id="fi-main-sidebar"
        class="fi-sidebar fi-main-sidebar rp-sidebar"
    >
        {{ FilamentView::renderHook(PanelsRenderHook::SIDEBAR_START) }}

        {{-- A. ICON RAIL --}}
        <nav class="rp-rail" aria-label="{{ __('Modules') }}" x-on:keydown="railKeys($event)">
            <a class="rp-logo" @if ($homeUrl) href="{{ $homeUrl }}" @endif aria-label="{{ __('Hub') }}">
                <x-brand.mark class="size-6" />
            </a>

            <div class="rp-rail-scroll">
                @foreach ($rpModules as $m)
                    @php($navItem = $singleItem($m))
                    @php($navUrl = $navItem['url'] ?? null)
                    <button
                        type="button"
                        data-rail-btn
                        data-module="{{ $m['key'] }}"
                        @class(['rp-rail-btn', 'rp-pinned' => $m['pinned'], 'rp-addon' => $m['addon']])
                        x-bind:class="{ 'rp-active': module === '{{ $m['key'] }}' }"
                        x-bind:aria-current="module === '{{ $m['key'] }}' ? 'true' : 'false'"
                        aria-label="{{ $m['label'] }}"
                        @if ($m['addon'] && $m['addonUrl'])
                            x-on:click="window.location.href = @js($m['addonUrl'])"
                        @elseif ($navUrl && ($navItem['newTab'] ?? false))
                            x-on:click="window.open(@js($navUrl), '_blank', 'noopener')"
                        @elseif ($navUrl)
                            x-on:click="window.location.href = @js($navUrl)"
                        @else
                            x-on:click="selectModule('{{ $m['key'] }}')"
                        @endif
                    >
                        <x-filament::icon :icon="$m['icon']" class="rp-rail-icon" />
                        <span class="rp-rail-label">{{ $m['rail'] ?? $m['label'] }}</span>
                        @if ($m['addon'])
                            <span class="rp-addon-pill">{{ __('Add-on') }}</span>
                        @endif
                        <span class="rp-tooltip" role="tooltip">{{ $m['label'] }}</span>
                    </button>
                @endforeach
            </div>

            {{-- The signed-in user lives in the topbar (user menu). We don't repeat it in the rail foot,
                 where the name rendered dark-on-dark and wrapped onto two lines. --}}
        </nav>

        {{-- B. MODULE PANEL --}}
        <div class="rp-panel" x-show="$store.sidebar.isOpen" x-cloak>
            @foreach ($rpModules as $m)
                @if (! $m['addon'])
                    <section
                        class="rp-module"
                        data-module-panel="{{ $m['key'] }}"
                        x-show="module === '{{ $m['key'] }}'"
                        role="region"
                        aria-label="{{ $m['label'] }}"
                    >
                        <header class="rp-module-head">
                            <span class="rp-module-tile"><x-filament::icon :icon="$m['icon']" class="size-5" /></span>
                            <span class="rp-module-meta">
                                <span class="rp-module-name">{{ $m['label'] }}</span>
                                @if ($m['subtitle'])<span class="rp-module-sub">{{ $m['subtitle'] }}</span>@endif
                            </span>
                        </header>

                        {{-- Only on the restaurant panel (command palette). The platform panel relies on the
                             topbar's native global search, so we don't show a second search entry point. --}}
                        @if ($hasPalette)
                            <button type="button" data-palette-open class="rp-search">
                                <x-filament::icon icon="lucide-search" class="size-4" />
                                <span>{{ __('Find or go to') }}</span>
                                <kbd class="rp-kbd">Ctrl K</kbd>
                            </button>
                        @endif

                        <ul class="rp-items" x-on:keydown="panelKeys($event)">
                            @foreach ($m['entries'] as $entry)
                                @if ($entry['type'] === 'item')
                                    <li>
                                        <a
                                            href="{{ $entry['url'] }}"
                                            @class(['rp-item', 'rp-item-active' => $entry['active']])
                                            @if ($entry['active']) aria-current="page" @endif
                                            @if ($entry['newTab']) target="_blank" rel="noopener" @endif
                                            data-panel-item
                                        >
                                            @if ($entry['icon'])<x-filament::icon :icon="$entry['icon']" class="rp-item-icon" />@endif
                                            <span class="rp-item-label">{{ $entry['label'] }}</span>
                                            @if (filled($entry['badge']))<span class="rp-badge">{{ $entry['badge'] }}</span>@endif
                                            @if ($entry['newTab'])<x-filament::icon icon="lucide-external-link" class="rp-item-ext" />@endif
                                        </a>
                                    </li>
                                @else
                                    <li
                                        class="rp-acc"
                                        x-data="{ open: openCluster('{{ $entry['key'] }}', {{ $entry['open'] ? 'true' : 'false' }}) }"
                                        x-bind:class="{ 'rp-acc-open': open }"
                                    >
                                        <button
                                            type="button"
                                            class="rp-item rp-acc-btn"
                                            x-on:click="open = toggleCluster('{{ $entry['key'] }}')"
                                            x-bind:aria-expanded="open ? 'true' : 'false'"
                                        >
                                            <x-filament::icon :icon="$entry['icon']" class="rp-item-icon" />
                                            <span class="rp-item-label">{{ $entry['label'] }}</span>
                                            <x-filament::icon icon="lucide-chevron-down" class="rp-acc-chevron" />
                                        </button>
                                        <ul class="rp-acc-items" x-show="open" x-collapse>
                                            @foreach ($entry['children'] as $child)
                                                <li>
                                                    <a
                                                        href="{{ $child['url'] }}"
                                                        @class(['rp-item rp-acc-child', 'rp-item-active' => $child['active']])
                                                        @if ($child['active']) aria-current="page" @endif
                                                        data-panel-item
                                                    >
                                                        <span class="rp-item-label">{{ $child['label'] }}</span>
                                                        @if (filled($child['badge']))<span class="rp-badge">{{ $child['badge'] }}</span>@endif
                                                    </a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </li>
                                @endif
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endforeach

            <div class="rp-panel-foot">
                {{ FilamentView::renderHook(PanelsRenderHook::SIDEBAR_NAV_START) }}
                {{ FilamentView::renderHook(PanelsRenderHook::SIDEBAR_FOOTER) }}
                <button type="button" class="rp-collapse" x-on:click="$store.sidebar.close()" aria-label="{{ __('Collapse menu') }}">
                    <x-filament::icon icon="lucide-chevrons-left" class="size-4" />
                    <span>{{ __('Collapse') }}</span>
                </button>
            </div>
        </div>
    </div>
    {{-- format-ignore-end --}}

    <x-filament-actions::modals />

    <script>
        window.rpSidebar = function ({ active }) {
            return {
                module: active,
                init() {
                    // POS and Kitchen screen open with the panel collapsed.
                    try {
                        if (/\/manage\/[^/]+\/(pos|kds)(\/|$)/.test(window.location.pathname) && localStorage.getItem('rp:sidebar:touched') === null) {
                            this.$store.sidebar?.close?.();
                        }
                    } catch (e) {}
                },
                selectModule(key) {
                    this.module = key;
                    try { localStorage.setItem('rp:sidebar:touched', '1'); } catch (e) {}
                    if (! this.$store.sidebar.isOpen) {
                        this.$store.sidebar.open();
                    }
                    this.$nextTick(() => {
                        this.$root.querySelector(`[data-module-panel="${key}"] [data-panel-item]`)?.focus?.();
                    });
                },
                openCluster(key, fallback) {
                    try {
                        const v = localStorage.getItem('rp:acc:' + key);
                        if (v !== null) return v === '1';
                    } catch (e) {}
                    return fallback;
                },
                toggleCluster(key) {
                    let open;
                    try {
                        open = localStorage.getItem('rp:acc:' + key) !== '1';
                        localStorage.setItem('rp:acc:' + key, open ? '1' : '0');
                    } catch (e) { open = true; }
                    return open;
                },
                railKeys(e) {
                    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
                    const btns = [...this.$root.querySelectorAll('[data-rail-btn]')];
                    const i = btns.indexOf(document.activeElement);
                    if (i === -1) return;
                    e.preventDefault();
                    const next = e.key === 'ArrowDown' ? Math.min(i + 1, btns.length - 1) : Math.max(i - 1, 0);
                    btns[next].focus();
                },
                panelKeys(e) {
                    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
                    const items = [...e.currentTarget.querySelectorAll('[data-panel-item]:not([hidden])')]
                        .filter((el) => el.offsetParent !== null);
                    const i = items.indexOf(document.activeElement);
                    if (i === -1) return;
                    e.preventDefault();
                    const next = e.key === 'ArrowDown' ? Math.min(i + 1, items.length - 1) : Math.max(i - 1, 0);
                    items[next].focus();
                },
            };
        };
    </script>
</div>
