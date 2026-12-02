{{--
    Bar chart: rounded-top striped peach bars, the highlighted bar (latest by default) solid coral with its value above,
    dashed gridlines, 12px muted axis labels. $values are numbers; $format turns one into display text.
--}}
@props(['labels', 'values', 'format' => null, 'highlight' => null, 'height' => 200])
@php
    $format ??= fn ($v) => number_format((float) $v);
    $max = max(1, ...array_map('floatval', $values ?: [0]));
    $hi = $highlight ?? (count($values) - 1);
@endphp
<div {{ $attributes->class(['relative']) }}>
    <div class="relative" style="height: {{ $height }}px">
        @foreach ([1, 0.5] as $t)
            <div class="c-gridline absolute inset-x-0" style="top: {{ (1 - $t) * 100 }}%"><span class="absolute -top-2.5 end-0 text-[11px] text-[var(--text-muted)] tabular-nums">{{ $format($max * $t) }}</span></div>
        @endforeach
        <div class="c-gridline absolute inset-x-0 bottom-0"></div>
        <ol class="absolute inset-0 flex items-end gap-[6px] pe-16 pt-7">
            @foreach ($values as $i => $v)
                @php($pct = max(1.5, (float) $v / $max * 100))
                <li class="relative flex h-full flex-1 flex-col justify-end" title="{{ $labels[$i] }}: {{ $format($v) }}">
                    @if ($i === $hi)
                        <span class="absolute start-1/2 z-[1] -translate-x-1/2 whitespace-nowrap rounded-full bg-[var(--text-strong)] px-2 py-0.5 text-[11px] font-semibold text-[var(--card-solid)] tabular-nums" style="bottom: calc({{ $pct }}% + 6px)">{{ $format($v) }}</span>
                    @endif
                    <span @class(['c-bar block w-full', 'c-bar-hi' => $i === $hi]) style="height: {{ $pct }}%; animation-delay: {{ $i * 30 }}ms"></span>
                    <span class="sr-only">{{ $labels[$i] }}: {{ $format($v) }}</span>
                </li>
            @endforeach
        </ol>
    </div>
    <ol class="mt-2 flex gap-[6px] pe-16 text-[12px] text-[var(--text-muted)]" aria-hidden="true">
        @foreach ($labels as $l)<li class="min-w-0 flex-1 truncate text-center">{{ $l }}</li>@endforeach
    </ol>
</div>
