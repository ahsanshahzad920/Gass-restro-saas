{{--
    Bar chart: rounded-top striped peach bars; the latest bar solid coral with its value above. Hover/focus a bar for a
    tooltip (label, amount, count) while the others dim. Nice y-axis ticks; an empty state inside the plot when all are 0.
    $counts (optional) gives the count shown in the tooltip. A text summary is provided for screen readers.
--}}
@props(['labels', 'values', 'format' => null, 'counts' => [], 'countLabel' => null, 'highlight' => null, 'height' => 200, 'empty' => null])
@php
    $format ??= fn ($v) => number_format((float) $v);
    $raw = max(0, ...array_map('floatval', $values ?: [0]));
    // Nice ticks: step from {1, 2, 2.5, 5} × 10^n so the top tick covers the max with 3–4 lines.
    $step = 1;
    if ($raw > 0) {
        $rough = $raw / 3;
        $pow = 10 ** floor(log10($rough));
        foreach ([1, 2, 2.5, 5, 10] as $m) { if ($m * $pow >= $rough) { $step = $m * $pow; break; } }
    }
    $top = $raw > 0 ? ceil($raw / $step) * $step : 1;
    $ticks = $raw > 0 ? range($step, $top, $step) : [];
    $hi = $highlight ?? (count($values) - 1);
    $countLabel ??= __('orders');
    $summary = collect($values)->map(fn ($v, $i) => ($labels[$i] ?? '').' '.$format($v))->implode(', ');
@endphp
<figure {{ $attributes->class(['relative']) }}>
    <figcaption class="sr-only">{{ $summary }}</figcaption>
    <div class="relative" style="height: {{ $height }}px">
        @if ($raw <= 0)
            <div class="absolute inset-0 grid place-items-center rounded-[14px] bg-[var(--card-tint)] text-sm text-[var(--text-muted)]">{{ $empty ?? __('No paid revenue in this period') }}</div>
        @else
            @foreach ($ticks as $t)
                <div class="c-gridline absolute inset-x-0" style="bottom: {{ $t / $top * 100 }}%"><span class="absolute -top-2.5 end-0 text-[11px] text-[var(--text-muted)] tabular-nums">{{ $format($t) }}</span></div>
            @endforeach
            <div class="c-gridline absolute inset-x-0 bottom-0"></div>
            <ol class="c-bars absolute inset-0 flex items-end gap-[6px] pe-14 pt-7" aria-hidden="true">
                @foreach ($values as $i => $v)
                    @php($pct = max(1.5, (float) $v / $top * 100))
                    <li class="c-bar-wrap relative flex h-full flex-1 flex-col justify-end" tabindex="0">
                        @if ($i === $hi)
                            <span class="absolute start-1/2 z-[1] -translate-x-1/2 whitespace-nowrap rounded-full bg-[var(--text-strong)] px-2 py-0.5 text-[11px] font-semibold text-[var(--card-solid)] tabular-nums" style="bottom: calc({{ $pct }}% + 6px)">{{ $format($v) }}</span>
                        @endif
                        <span class="c-bar-tip absolute start-1/2 z-[2] -translate-x-1/2 whitespace-nowrap rounded-[10px] border border-[var(--card-border)] bg-[var(--card-solid)] px-2.5 py-1.5 text-start text-[12px] shadow-lg" style="bottom: calc({{ $pct }}% + 8px)">
                            <span class="block font-semibold text-[var(--text-strong)]">{{ $labels[$i] ?? '' }}</span>
                            <span class="block tabular-nums">{{ $format($v) }}@if (isset($counts[$i])) · {{ number_format($counts[$i]) }} {{ $countLabel }}@endif</span>
                        </span>
                        <span @class(['c-bar block w-full transition-opacity duration-150', 'c-bar-hi' => $i === $hi]) style="height: {{ $pct }}%; animation-delay: {{ $i * 30 }}ms"></span>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
    @if ($raw > 0)
        <ol class="mt-2 flex gap-[6px] pe-14 text-[12px] text-[var(--text-muted)]" aria-hidden="true">
            @foreach ($labels as $l)<li class="min-w-0 flex-1 truncate text-center">{{ $l }}</li>@endforeach
        </ol>
    @endif
</figure>
