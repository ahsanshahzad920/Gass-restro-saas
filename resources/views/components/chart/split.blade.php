@props(['title', 'parts', 'format' => null])
@php
    $format ??= fn ($v) => number_format($v);
    $total = max(1, array_sum($parts));
    $shown = array_slice($parts, 0, 4, true);
    if (count($parts) > 4) { $shown[__('Other')] = array_sum(array_slice($parts, 4)); }
    $colors = ['var(--color-chart-a)', 'var(--color-chart-b)', 'var(--color-chart-c)', 'var(--color-chart-d)', 'var(--color-chart-rest)'];
@endphp
<figure {{ $attributes->class('panel p-6') }}>
    <figcaption><h3 class="text-xl font-bold">{{ $title }}</h3></figcaption>
    <div class="chart-split mt-5" role="img" aria-label="{{ collect($shown)->map(fn ($v, $n) => $n.' '.round($v / $total * 100).'%')->implode(', ') }}">@foreach (array_values($shown) as $i => $value)@if ($value > 0)<span style="width: {{ $value / $total * 100 }}%; background: {{ $colors[$i] }}"></span>@endif @endforeach</div>
    <ul class="mt-4 grid gap-2">@foreach ($shown as $name => $value)<li class="flex items-center gap-3"><span class="size-3 shrink-0 rounded-[3px]" style="background: {{ $colors[$loop->index] }}"></span><span class="min-w-0 break-words">{{ $name }}</span><span class="ms-auto shrink-0 tabular-nums text-ink-soft"><bdi>{{ $format($value) }}</bdi></span><b class="w-12 shrink-0 text-end tabular-nums" dir="ltr">{{ round($value / $total * 100) }}%</b></li>@endforeach</ul>
</figure>
