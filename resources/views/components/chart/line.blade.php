@props(['title', 'labels', 'series', 'sub' => null, 'format' => null, 'scale' => 1])
@php
    $plot = \App\Support\Design\Plot::upTo(array_merge(...array_values($series)));
    $colors = array_map(fn ($c) => "var(--color-chart-$c)", ['a', 'b', 'c', 'd']);
@endphp
<x-chart.frame kind="line" :title="$title" :sub="$sub" :labels="$labels" :series="$series" :format="$format" :plot="$plot" :scale="$scale" :colors="$colors" {{ $attributes }}>
    <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
        @foreach (array_values($series) as $i => $values)
            @if (count($series) === 1)<path d="{{ $plot->line($values) }} L100 100 L0 100 Z" fill="{{ $colors[$i] }}" opacity=".1" />@endif
            <path class="chart-line" d="{{ $plot->line($values) }}" stroke="{{ $colors[$i] }}" />
        @endforeach
    </svg>
    @foreach (array_values($series) as $i => $values)<span class="chart-dot" style="inset-inline-start: 100%; margin-inline: -0.325rem; bottom: {{ $plot->height(end($values)) }}%; background: {{ $colors[$i] }}" aria-hidden="true"></span>@endforeach
    <span class="chart-cross" hidden></span>
</x-chart.frame>
