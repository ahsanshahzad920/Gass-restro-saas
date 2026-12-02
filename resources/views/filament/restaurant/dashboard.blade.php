@php
    $money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m);
    $presets = ['today' => __('Today'), 'yesterday' => __('Yesterday'), 'last_7' => __('Last 7 days'), 'last_30' => __('Last 30 days'), 'this_month' => __('This month'), 'this_year' => __('This year'), 'custom' => __('Custom range')];
    $filters = $this->filters();
@endphp
<x-filament-panels::page>
    <div wire:poll.60s class="flex flex-wrap items-end gap-3">
        <h1 class="me-auto text-2xl font-extrabold">{{ $this->getTitle() }}
            <span class="block text-sm font-normal text-ink-soft">{{ $filters->from->format('j M Y') }}@if ($filters->days() > 1) – {{ $filters->until->format('j M Y') }}@endif · {{ __('business days') }}</span></h1>
        <label class="grid gap-1"><span class="text-sm font-medium">{{ __('Period') }}</span>
            <select wire:model.live="preset" class="input">@foreach ($presets as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
        @if ($preset === 'custom')
            <label class="grid gap-1"><span class="text-sm font-medium">{{ __('From') }}</span><input type="date" wire:model.live="from" class="input"></label>
            <label class="grid gap-1"><span class="text-sm font-medium">{{ __('Until') }}</span><input type="date" wire:model.live="until" class="input"></label>
        @endif
        <label class="grid gap-1"><span class="text-sm font-medium">{{ __('Branch') }}</span>
            <select wire:model.live="branch" class="input"><option value="all">{{ __('All branches') }}</option>@foreach ($this->branchOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
        <button type="button" class="btn btn-quiet" wire:click="$refresh"><x-ui.icon name="refresh-cw" class="size-4" />{{ __('Refresh') }}</button>
        <button type="button" @class(['btn', 'btn-primary' => $editing, 'btn-quiet' => ! $editing]) wire:click="$toggle('editing')" aria-pressed="{{ $editing ? 'true' : 'false' }}"><x-ui.icon name="move" class="size-4" />{{ $editing ? __('Done') : __('Edit layout') }}</button>
        <button type="button" class="btn btn-quiet" x-on:click="$dispatch('open-drawer')"><x-ui.icon name="sliders-horizontal" class="size-4" />{{ __('Customize dashboard') }}</button>
    </div>

    @if ($this instanceof \App\Filament\Restaurant\Pages\Hub)
        @include('filament.restaurant.overview')
        <h2 class="mt-2 text-[15px] font-semibold text-[var(--text-strong)]">{{ __('Your widgets') }}</h2>
    @endif

    {{-- Widgets. In edit mode they can be dragged; the new order is saved for this person. --}}
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4"
        x-data="{ dragging: null }"
        @if ($editing) x-on:drop.prevent="$wire.reorder([...$el.querySelectorAll('[data-widget]')].map(n => n.dataset.widget))" x-on:dragover.prevent @endif>
        @forelse ($this->visibleWidgets() as $item)
            @php($w = $item['widget'])
            @php($d = $item['data'])
            <section data-widget="{{ $w->key }}" wire:key="w-{{ $w->key }}"
                @class(['panel relative p-5', 'md:col-span-2' => $w->span >= 2, 'xl:col-span-2' => $w->span === 2, 'xl:col-span-4' => $w->span >= 3, 'cursor-move ring-2 ring-dashed ring-line-strong' => $editing])
                @if ($editing) draggable="true"
                    x-on:dragstart="dragging = $el"
                    x-on:dragover.prevent="if (dragging && dragging !== $el) { const r = $el.getBoundingClientRect(); $el.parentNode.insertBefore(dragging, (event.clientX - r.left) > r.width / 2 ? $el.nextSibling : $el) }"
                    x-on:dragend="dragging = null" @endif
                aria-labelledby="wt-{{ $w->key }}">
                <h2 id="wt-{{ $w->key }}" class="flex items-center gap-2 font-semibold text-ink-soft">@if ($editing)<x-ui.icon name="grip-vertical" class="size-4" />@endif{{ $w->label }}</h2>
                @switch($w->type)
                    @case('kpi')
                        @php($delta = $this::delta($d['value'], $d['previous'] ?? null))
                        <p class="mt-2 text-3xl font-extrabold tabular-nums">{{ $this->format($d['format'] ?? 'number', $d['value']) }}</p>
                        @if ($delta !== null)
                            <p @class(['mt-1 flex items-center gap-1 text-sm font-semibold', 'text-primary-ink' => ($delta >= 0) !== ($d['lower_is_better'] ?? false), 'text-danger' => ($delta >= 0) === ($d['lower_is_better'] ?? false) && $delta !== 0])>
                                <x-ui.icon :name="$delta >= 0 ? 'trending-up' : 'trending-down'" class="size-4" />{{ ($delta > 0 ? '+' : '').$delta }}% <span class="font-normal text-ink-soft">{{ __('vs previous period') }}</span></p>
                        @elseif (isset($d['hint']))<p class="mt-1 text-sm text-ink-soft">{{ $d['hint'] }}</p>@endif
                        @break
                    @case('bars')
                        @if (array_sum(array_merge(...array_values($d['series'] ?: [[0]]))) > 0)
                            <x-chart.bars class="mt-3 !p-0 !shadow-none !border-0" :title="''" :labels="$d['labels']" :series="$d['series']"
                                :format="($d['money'] ?? false) ? $money : null" :scale="($d['money'] ?? false) ? \App\Filament\Restaurant\Concerns\Money::scale() : 1" />
                        @else<p class="mt-3 text-ink-soft">{{ __('Nothing in this period.') }}</p>@endif
                        @break
                    @case('split')
                        @if (array_sum($d['parts']) > 0)
                            <x-chart.split class="mt-3 !p-0 !shadow-none !border-0" :title="''" :parts="$d['parts']" :format="($d['money'] ?? false) ? $money : null" />
                        @else<p class="mt-3 text-ink-soft">{{ __('Nothing in this period.') }}</p>@endif
                        @break
                    @default
                        <ol class="mt-3 grid gap-2">
                            @forelse ($d['rows'] as [$label, $value])
                                <li class="flex justify-between gap-3 border-b border-line pb-1 last:border-0"><span class="min-w-0 truncate">{{ $label }}</span><span class="shrink-0 tabular-nums">{{ $value }}</span></li>
                            @empty
                                <li class="text-ink-soft">{{ $d['empty'] ?? __('Nothing in this period.') }}</li>
                            @endforelse
                        </ol>
                @endswitch
            </section>
        @empty
            <p class="text-ink-soft md:col-span-2 xl:col-span-4">{{ __('All widgets are hidden. Use “Customize dashboard” to show some.') }}</p>
        @endforelse
    </div>

    {{-- Customize drawer --}}
    <div x-data="{ open: false, q: '' }" x-on:open-drawer.window="open = true" x-on:keydown.escape.window="open = false">
        <div x-show="open" x-cloak class="fixed inset-0 z-40 bg-ink/40" x-on:click="open = false"></div>
        <aside x-show="open" x-cloak class="fixed inset-y-0 end-0 z-50 flex w-full max-w-sm flex-col gap-4 bg-card p-5 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="customize-title">
            <div class="flex items-center justify-between"><h2 id="customize-title" class="text-xl font-bold">{{ __('Customize dashboard') }}</h2>
                <button type="button" class="btn btn-quiet btn-icon" x-on:click="open = false" aria-label="{{ __('Close') }}"><x-ui.icon name="x" class="size-5" /></button></div>
            <input type="search" x-model="q" class="input" placeholder="{{ __('Search widgets') }}" aria-label="{{ __('Search widgets') }}">
            @php($cat = $this->catalogue())
            @foreach (['visible' => [true, __('Visible')], 'hidden' => [false, __('Hidden')]] as $group => [$state, $title])
                <section>
                    <h3 class="mb-2 font-semibold">{{ $title }}</h3>
                    <ul class="grid gap-1" x-data="{ dragging: null }" x-on:drop.prevent="$wire.reorder([...document.querySelectorAll('[data-cat]')].map(n => n.dataset.cat))" x-on:dragover.prevent>
                        @foreach (array_filter($cat, fn ($w) => $w['visible'] === $state) as $w)
                            <li data-cat="{{ $w['key'] }}" draggable="true" x-show="'{{ \Illuminate\Support\Str::lower($w['label']) }}'.includes(q.toLowerCase())"
                                x-on:dragstart="dragging = $el" x-on:dragend="dragging = null"
                                x-on:dragover.prevent="if (dragging && dragging !== $el) $el.parentNode.insertBefore(dragging, $el)"
                                class="flex min-h-11 cursor-move items-center gap-2 rounded-xl border border-line px-3">
                                <x-ui.icon name="grip-vertical" class="size-4 text-ink-soft" /><span class="flex-1">{{ $w['label'] }}</span>
                                <button type="button" class="btn btn-quiet btn-small" wire:click="toggle('{{ $w['key'] }}')">{{ $state ? __('Hide') : __('Show') }}</button>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
            <button type="button" class="btn btn-quiet mt-auto" wire:click="resetLayout" wire:confirm="{{ __('Go back to the standard widgets?') }}">{{ __('Reset to default') }}</button>
        </aside>
    </div>
</x-filament-panels::page>
