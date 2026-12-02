{{-- KPI card: label + kebab top, big value + delta chip bottom. $delta: % change vs previous period, null = no previous data ("—"). --}}
@props(['label', 'value', 'delta' => null, 'lowerIsBetter' => false, 'icon' => null, 'sub' => null, 'menu' => []])
<section {{ $attributes->class(['c-card flex min-h-[140px] flex-col justify-between gap-4']) }} aria-label="{{ $label }}">
    <div class="flex items-start justify-between gap-2">
        <div class="flex items-center gap-2">
            @if ($icon)<span class="grid size-6 place-items-center rounded-lg bg-[var(--coral-50)] text-[var(--coral-500)]"><x-filament::icon :icon="$icon" class="size-4" /></span>@endif
            <h2 class="c-label">{{ $label }}</h2>
        </div>
        @if ($menu)
            <div x-data="{ open: false }" class="relative">
                <button type="button" class="c-icon-btn" x-on:click="open = !open" :aria-expanded="open.toString()" aria-label="{{ __('More for :label', ['label' => $label]) }}"><x-filament::icon icon="lucide-ellipsis-vertical" class="size-4" /></button>
                <div x-show="open" x-cloak x-on:click.outside="open = false" class="absolute end-0 z-10 mt-1 grid min-w-40 rounded-xl border border-[var(--card-border)] bg-[var(--card-solid)] p-1 text-sm shadow-lg">
                    @foreach ($menu as $text => $href)<a href="{{ $href }}" class="rounded-lg px-3 py-2 hover:bg-[var(--card-tint)]">{{ $text }}</a>@endforeach
                </div>
            </div>
        @endif
    </div>
    <div class="flex flex-wrap items-end justify-between gap-2">
        <p class="c-value">{{ $value }}</p>
        <div class="flex flex-col items-end gap-1">
            @if ($delta === null)
                <span class="c-chip c-chip-neutral" title="{{ __('No previous period to compare') }}">—</span>
            @else
                @php($good = ($delta >= 0) !== $lowerIsBetter)
                <span @class(['c-chip', 'c-chip-pos' => $good, 'c-chip-neg' => ! $good])>{{ $delta >= 0 ? '↑' : '↓' }} {{ number_format(abs($delta), 1) }}%</span>
            @endif
            @if ($sub)<span class="text-xs text-[var(--text-muted)]">{{ $sub }}</span>@endif
        </div>
    </div>
</section>
