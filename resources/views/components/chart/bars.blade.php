@props(['title', 'labels', 'series', 'sub' => null, 'format' => null, 'scale' => 1])
@php
    $plot = \App\Support\Design\Plot::upTo(array_merge(...array_values($series)));
    $colors = array_map(fn ($c) => "var(--color-chart-$c)", ['a', 'b', 'c', 'd']);
@endphp
<x-chart.frame kind="bars" :title="$title" :sub="$sub" :labels="$labels" :series="$series" :format="$format" :plot="$plot" :scale="$scale" :colors="$colors" {{ $attributes }}>
    <div class="chart-slots" aria-hidden="true">@foreach ($labels as $at => $label)<div class="chart-slot">@foreach (array_values($series) as $i => $values)<span class="chart-bar" style="height: {{ $plot->height($values[$at]) }}%; background: {{ $colors[$i] }}"></span>@endforeach</div>@endforeach</div>
</x-chart.frame>
