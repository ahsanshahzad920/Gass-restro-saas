{{-- Donut/ring: 16px coral + peach segments on a peach track, centred value + caption, legend with % below. $parts: label => number. --}}
@props(['parts', 'value', 'caption', 'format' => null])
@php
    $format ??= fn ($v) => number_format((float) $v);
    $colours = ['#e8603c', '#f6a58c', '#8e331c', '#fac7b6', '#b23f21', '#d9c3ba'];
    $total = array_sum($parts);
    $r = 52;
    $c = 2 * M_PI * $r;
    $offset = 0;
@endphp
<div {{ $attributes->class(['grid justify-items-center gap-4']) }}>
    <div class="relative size-44">
        <svg viewBox="0 0 128 128" class="c-ring size-full -rotate-90" role="img" aria-label="{{ $caption }}: {{ $value }}">
            <circle cx="64" cy="64" r="{{ $r }}" fill="none" stroke="var(--chart-track)" stroke-width="16" />
            @if ($total > 0)
                @foreach ($parts as $segLabel => $v)
                    @php($i = $loop->index)
                    @php($len = $v / $total * $c)
                    @if ($len > 0)
                        <circle data-seg cx="64" cy="64" r="{{ $r }}" fill="none" stroke="{{ $colours[$i % count($colours)] }}" stroke-width="16" stroke-dasharray="{{ count($parts) > 1 ? max(0, $len - 2) : $len }} {{ $c }}" stroke-dashoffset="{{ -$offset }}"><title>{{ $segLabel }}: {{ $format($v) }} ({{ round($v / $total * 100) }}%)</title></circle>
                    @endif
                    @php($offset += $len)
                @endforeach
            @endif
        </svg>
        <div class="absolute inset-0 grid place-content-center px-6 text-center">
            <p class="text-[20px] font-bold leading-tight text-[var(--text-strong)] tabular-nums">{{ $value }}</p>
            <p class="c-label">{{ $caption }}</p>
        </div>
    </div>
    <ul class="grid w-full gap-1.5 text-sm">
        @forelse ($parts as $label => $v)
            <li class="flex items-center justify-between gap-2">
                <span class="flex items-center gap-2"><span class="size-2.5 rounded-full" style="background: {{ $colours[$loop->index % count($colours)] }}"></span>{{ $label }}</span>
                <span class="tabular-nums text-[var(--text-muted)]">{{ $format($v) }} · <strong class="text-[var(--text-strong)]">{{ $total > 0 ? round($v / $total * 100) : 0 }}%</strong></span>
            </li>
        @empty
            <li class="text-center text-[var(--text-muted)]">{{ __('Nothing in this period.') }}</li>
        @endforelse
    </ul>
</div>
