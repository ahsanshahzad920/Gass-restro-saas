@props(['label', 'value', 'delta' => null, 'better' => 'up', 'against' => null, 'trend' => []])
@php
    $up = $delta !== null && ! str_starts_with($delta, '-') && ! str_starts_with($delta, '−');
    $good = $up === ($better === 'up');
    $peak = $trend === [] ? 1 : max(1, ...$trend);
    $path = collect($trend)->map(fn ($v, $i) => ($i ? 'L' : 'M').round($i / max(1, count($trend) - 1) * 100, 2).' '.round(28 - $v / $peak * 24, 2))->implode(' ');
@endphp
<div {{ $attributes->class('panel p-5') }}>
    <p class="text-ink-soft">{{ $label }}</p>
    <p class="mt-1 break-words font-display text-[clamp(1.5rem,7vw,2.1rem)] font-extrabold leading-tight" dir="auto">{{ $value }}</p>
    <div class="mt-2 flex items-end justify-between gap-4">
        @if ($delta)<p class="text-sm"><span class="inline-flex items-center gap-1 font-bold {{ $good ? 'text-primary-ink' : 'text-danger' }}"><x-ui.icon :name="$up ? 'arrow-up-right' : 'arrow-down-right'" class="size-4" /><bdi dir="ltr">{{ $delta }}</bdi></span> <span class="text-ink-soft">{{ $against }}</span></p>@endif
        @if ($trend)<svg viewBox="0 0 100 30" preserveAspectRatio="none" class="h-8 w-24 shrink-0" aria-hidden="true"><path d="{{ $path }}" class="chart-line" stroke="var(--color-chart-rest)" /></svg>@endif
    </div>
</div>
