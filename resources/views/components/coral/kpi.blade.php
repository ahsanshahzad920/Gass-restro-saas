{{-- KPI card (~112px): icon tile + label + ⋮ on top, value and delta chip on one line. No delta chip without previous data. --}}
@props(['label', 'value', 'delta' => null, 'lowerIsBetter' => false, 'icon' => null, 'sub' => null, 'menu' => []])
<section {{ $attributes->class(['c-card flex min-h-[112px] flex-col justify-between gap-3 !py-4']) }} aria-label="{{ $label }}">
    <div class="flex items-center justify-between gap-2">
        <div class="flex min-w-0 items-center gap-2">
            @if ($icon)<span class="grid size-7 shrink-0 place-items-center rounded-lg bg-[var(--coral-50)] text-[var(--coral-500)]"><x-filament::icon :icon="$icon" class="size-4" /></span>@endif
            <h2 class="c-label truncate">{{ $label }}</h2>
        </div>
        @if ($menu)
            <div x-data="{ open: false }" class="relative" x-on:keydown.escape="open = false">
                <button type="button" class="c-icon-btn" x-on:click="open = !open" :aria-expanded="open.toString()" aria-haspopup="menu" aria-label="{{ __('More for :label', ['label' => $label]) }}"><x-filament::icon icon="lucide-ellipsis-vertical" class="size-4" /></button>
                <div x-show="open" x-cloak x-on:click.outside="open = false" role="menu" class="absolute end-0 z-10 mt-1 grid min-w-40 rounded-xl border border-[var(--card-border)] bg-[var(--card-solid)] p-1 text-sm shadow-lg">
                    @foreach ($menu as $text => $href)<a role="menuitem" href="{{ $href }}" class="rounded-lg px-3 py-2 hover:bg-[var(--card-tint)]">{{ $text }}</a>@endforeach
                </div>
            </div>
        @endif
    </div>
    <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
        <p class="c-value">{{ $value }}</p>
        @if ($delta !== null)
            @php($good = ($delta >= 0) !== $lowerIsBetter)
            <span @class(['c-chip', 'c-chip-pos' => $good, 'c-chip-neg' => ! $good])>{{ $delta >= 0 ? '↑' : '↓' }} {{ number_format(abs($delta), 1) }}%</span>
        @endif
        @if ($sub)<span class="text-xs text-[var(--text-muted)]">{{ $sub }}</span>@endif
    </div>
</section>
