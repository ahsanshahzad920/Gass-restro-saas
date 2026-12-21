@php
    $counts = $this->counts();
    $late = $this->lateMinutes();
    $stale = $this->staleCount();
    // State colours shared by tabs and cards.
    $dot = ['new' => '#2563eb', 'preparing' => '#7c3aed', 'ready' => 'var(--em,#0f8a52)', 'delayed' => '#dc2626', 'completed' => '#64748b'];
    // Type/channel badge presentation: [key, label, colour, icon-svg].
    $typeIcons = [
        'dine_in' => '<path d="M5 3v7a2 2 0 0 0 2 2h0a2 2 0 0 0 2-2V3"/><path d="M7 12v9"/><path d="M16 3c-1.5 0-2.5 2-2.5 5 0 2 .8 3 2 3.3V21"/>',
        'pickup' => '<path d="M6 8h12l1 12H5zM9 8a3 3 0 0 1 6 0"/>',
        'delivery' => '<circle cx="6" cy="18" r="2"/><circle cx="18" cy="18" r="2"/><path d="M8 18h8M18 18l-3-9h-3M5 7h3l2 7"/>',
        'qr' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3M21 14v3M14 21h3M21 21v-3"/>',
        'online' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.5 3 14.5 0 18M12 3c-3 3.5-3 14.5 0 18"/>',
    ];
    $typeColor = ['dine_in' => '#0f8a52', 'pickup' => '#b45309', 'delivery' => '#2563eb', 'qr' => '#7c3aed', 'online' => '#0e7490'];
    $present = function ($order) {
        $ch = $order->channel?->value;
        $ty = $order->type?->value;
        if ($ch === 'table_qr') return ['qr', __('QR')];
        if ($ty === 'dine_in') return ['dine_in', __('Dine-in')];
        if ($ty === 'delivery') return ['delivery', __('Delivery')];
        if (in_array($ty, ['pickup', 'collection'], true)) return ['pickup', __('Pickup')];
        if (in_array($ch, ['website', 'api'], true)) return ['online', __('Online')];
        return [$ty ?: 'online', __(ucfirst(str_replace('_', ' ', (string) $ty)))];
    };
    $person = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>';
@endphp

<x-filament-panels::page>
<div x-data="kds()" x-init="init()" :class="{ 'kds-kiosk': kiosk, 'kds-dark': dark }" class="kds-root flex flex-col gap-4" wire:poll.5s="refreshTickets">

    {{-- One-time "enable sound" banner --}}
    <div x-show="sound && !audioReady" x-cloak class="kds-banner" @click="unlockAudio()" role="button" tabindex="0">
        🔔 {{ __('Tap anywhere to enable the new-order sound') }}
    </div>

    {{-- Toolbar --}}
    <div class="kds-toolbar">
        <div class="kds-tools-l">
            <select wire:model.live="branch" class="input" aria-label="{{ __('Branch') }}">@foreach ($this->branchOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
            <select wire:model.live="station" class="input" aria-label="{{ __('Station') }}"><option value="">{{ __('All stations') }}</option>@foreach ($this->stations() as $s)<option value="{{ $s }}">{{ ucfirst($s) }}</option>@endforeach</select>
            <input type="search" wire:model.live.debounce.400ms="search" class="input" placeholder="{{ __('Order # or customer') }}" aria-label="{{ __('Search') }}">
            <select wire:model.live="type" class="input" aria-label="{{ __('Order type') }}">
                <option value="all">{{ __('All types') }}</option><option value="dine_in">{{ __('Dine-in') }}</option><option value="pickup">{{ __('Pickup') }}</option><option value="delivery">{{ __('Delivery') }}</option><option value="qr">{{ __('QR') }}</option><option value="online">{{ __('Online') }}</option>
            </select>
        </div>
        <div class="kds-tools-r">
            <select wire:model.live="sort" class="input" aria-label="{{ __('Sort') }}"><option value="priority">{{ __('Priority first') }}</option><option value="oldest">{{ __('Oldest first') }}</option><option value="newest">{{ __('Newest first') }}</option></select>
            <select wire:model.live="late" class="input" aria-label="{{ __('Late after') }}">@foreach ([10, 15, 20, 30] as $m)<option value="{{ $m }}" @selected($late === $m)>{{ __(':m min', ['m' => $m]) }}</option>@endforeach</select>
            <button type="button" class="kds-iconbtn" @click="toggleSound()" :aria-pressed="sound.toString()" :aria-label="sound ? '{{ __('Mute') }}' : '{{ __('Unmute') }}'">
                <span x-show="sound">🔊</span><span x-show="!sound" x-cloak>🔇</span>
            </button>
            <button type="button" class="kds-iconbtn" @click="toggleDark()" :aria-pressed="dark.toString()" aria-label="{{ __('Dark board') }}">🌓</button>
            <button type="button" class="kds-iconbtn" @click="toggleFullscreen()" aria-label="{{ __('Fullscreen kitchen mode') }}">⛶</button>
            <span class="kds-live" :class="{ 'is-down': reconnecting }" role="status" aria-live="polite">
                <span class="kds-dot"></span><span x-text="reconnecting ? '{{ __('Reconnecting…') }}' : ('{{ __('Updated') }} ' + clock + ' · {{ __('Live') }}')"></span>
            </span>
        </div>
    </div>

    {{-- Underline tabs --}}
    <div class="kds-tabs" role="tablist" aria-label="{{ __('Tickets') }}">
        @php($tabs = ['active' => [__('Active'), null, $counts['new'] + $counts['preparing'] + $counts['ready']], 'new' => [__('New'), 'new', $counts['new']], 'preparing' => [__('Preparing'), 'preparing', $counts['preparing']], 'ready' => [__('Ready'), 'ready', $counts['ready']], 'delayed' => [__('Delayed'), 'delayed', $counts['late']], 'completed' => [__('Completed'), 'completed', $counts['completed']]])
        @foreach ($tabs as $key => [$label, $color, $n])
            <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')" @class(['kds-tab', 'is-active' => $tab === $key])>
                @if ($color)<span class="kds-dot" style="background:{{ $dot[$color] }}"></span>@endif
                {{ $label }} <span class="kds-count">{{ $n }}</span>
            </button>
        @endforeach
    </div>

    @if ($stale > 0)
        <p class="kds-stale">{{ trans_choice(':count old ticket hidden|:count old tickets hidden', $stale, ['count' => $stale]) }} · <button type="button" class="kds-link" wire:click="$set('showStale', true)">{{ __('Show') }}</button></p>
    @endif

    {{-- Ticket grid --}}
    @php($orders = $this->orders())
    <div class="kds-grid">
        @forelse ($orders as $order)
            @php($ready = $order->items->where('kitchen_status', 'ready')->count())
            @php($total = $order->items->count())
            @continue($total === 0)
            @php($sv = $order->status->value)
            @php($isLate = $order->placed_at->lt(now()->subMinutes($late)) && in_array($sv, ['new', 'accepted', 'preparing'], true))
            @php($state = $isLate ? 'delayed' : ($sv === 'new' ? 'new' : (in_array($sv, ['accepted', 'preparing'], true) ? 'preparing' : ($sv === 'ready' ? 'ready' : 'completed'))))
            @php([$tk, $tl] = $present($order))
            <article class="kds-card" data-id="{{ $order->id }}" style="--st:{{ $dot[$state] }}" wire:key="t{{ $order->id }}" aria-labelledby="t{{ $order->id }}-h">
                <header class="kds-card-h">
                    <div class="kds-no">
                        <h2 id="t{{ $order->id }}-h" class="kds-num">#{{ str_pad((string) ($order->daily_number ?? $order->id), 2, '0', STR_PAD_LEFT) }}</h2>
                        <span class="kds-type" style="--tc:{{ $typeColor[$tk] ?? '#64748b' }}"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $typeIcons[$tk] ?? '' !!}</svg>{{ $tl }}</span>
                        @if ($order->is_test)<span class="kds-type" style="--tc:#b45309">{{ __('Test') }}</span>@endif
                    </div>
                    <div class="kds-timer" data-created="{{ $order->placed_at->toIso8601String() }}" data-late="{{ $late * 60 }}" :class="{ 'is-late': isLate($el) }">
                        <span class="kds-elapsed">{{ __('elapsed') }}</span>
                        <span class="kds-clock" x-text="fmt($el.parentElement)">—</span>
                    </div>
                </header>

                <div class="kds-meta">
                    <span class="kds-cust">{!! $person !!} {{ $order->customer_name ?: __('Guest') }}</span>
                    @if ($order->table_name)<span class="kds-chip">{{ __('T:name', ['name' => $order->table_name]) }}</span>@endif
                </div>

                @php($baseState = $sv === 'new' ? 'new' : (in_array($sv, ['accepted', 'preparing'], true) ? 'preparing' : ($sv === 'ready' ? 'ready' : 'completed')))
                <div class="kds-badges">
                    <span class="kds-state" style="--st:{{ $dot[$baseState] }}">{{ ucfirst($baseState) }}</span>
                    @if ($isLate)<span class="kds-state" style="--st:#dc2626">{{ __('Delayed') }}</span>@endif
                    <span class="kds-prep">@if ($order->estimated_ready_at){{ __('~:m min', ['m' => max(1, (int) round($order->placed_at->diffInMinutes($order->estimated_ready_at)))]) }}@else{{ __('No prep estimate') }}@endif</span>
                </div>

                <ul class="kds-items">
                    @foreach ($order->items as $item)
                        @php($done = $item->kitchen_status === 'ready')
                        <li @class(['kds-item', 'is-done' => $done])>
                            <span class="kds-qty">{{ $item->quantity }}</span>
                            <div class="kds-item-body">
                                <p class="kds-item-name">{{ $item->name }}</p>
                                @foreach ($item->addons as $addon)<p class="kds-mod">{{ $addon->name }}</p>@endforeach
                                @if ($item->notes)<p class="kds-note">“{{ $item->notes }}”</p>@endif
                            </div>
                            @can('kds.bump')
                                <div class="kds-item-act">
                                    <span class="kds-ichip kds-ichip-{{ $item->kitchen_status }}">{{ ucfirst($item->kitchen_status) }}</span>
                                    @if ($item->kitchen_status === 'new')
                                        <button type="button" class="kds-ibtn" wire:click="itemStatus({{ $item->id }}, 'preparing')" wire:loading.attr="disabled" wire:target="itemStatus({{ $item->id }}, 'preparing')">{{ __('Start') }}</button>
                                    @elseif ($item->kitchen_status === 'preparing')
                                        <button type="button" class="kds-ibtn is-primary" wire:click="itemStatus({{ $item->id }}, 'ready')" wire:loading.attr="disabled" wire:target="itemStatus({{ $item->id }}, 'ready')">{{ __('Ready') }}</button>
                                    @else
                                        <button type="button" class="kds-ibtn is-done" wire:click="itemStatus({{ $item->id }}, 'preparing')" aria-label="{{ __('Undo ready') }}">✓</button>
                                    @endif
                                </div>
                            @endcan
                        </li>
                    @endforeach
                </ul>

                <footer class="kds-foot">
                    <p class="kds-ref">{{ $order->reference ?: ('#'.$order->id) }} · {{ $order->placed_at->format('H:i') }} · {{ __(':r / :t items ready', ['r' => $ready, 't' => $total]) }}</p>
                    @can('kds.bump')
                        @if ($sv === 'completed')
                            <button type="button" class="kds-action is-recall" wire:click="recall({{ $order->id }})" wire:loading.attr="disabled" wire:target="recall({{ $order->id }})">{{ __('Recall') }}</button>
                        @elseif ($sv === 'new')
                            <button type="button" class="kds-action" wire:click="startAll({{ $order->id }})" wire:loading.attr="disabled" wire:target="startAll({{ $order->id }})">{{ __('Start all items') }}</button>
                        @elseif ($sv === 'ready')
                            <button type="button" class="kds-action is-primary" wire:click="bump({{ $order->id }})" wire:loading.attr="disabled" wire:target="bump({{ $order->id }})">{{ __('Bump / Complete') }}</button>
                        @else
                            <button type="button" class="kds-action is-primary" wire:click="bump({{ $order->id }})" wire:loading.attr="disabled" wire:target="bump({{ $order->id }})">{{ __('Mark all ready') }}</button>
                        @endif
                    @endcan
                </footer>
            </article>
        @empty
            <p class="kds-empty">{{ __('No tickets in :tab.', ['tab' => ucfirst($tab)]) }} {{ __('New orders appear here by themselves.') }}</p>
        @endforelse
    </div>
</div>

@include('filament.restaurant.partials.kds-assets')
</x-filament-panels::page>
