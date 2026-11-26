@props(['kind', 'title', 'sub' => null, 'labels', 'series', 'format' => null, 'plot', 'colors', 'scale' => 1])
{{-- One chart style. The table is the data; the drawing and the tooltip repeat it. --}}
@php
    $format ??= fn ($v) => number_format($v);
    $keep = max(1, (int) ceil(count($labels) / 7));
@endphp
<figure data-chart="{{ $kind }}" {{ $attributes->class('panel p-6') }}>
    <figcaption><h3 class="text-xl font-bold">{{ $title }}</h3>@if ($sub)<p class="text-ink-soft">{{ $sub }}</p>@endif</figcaption>
    @if (count($series) > 1)<ul class="mt-3 flex flex-wrap gap-x-5 gap-y-1">@foreach (array_keys($series) as $i => $name)<li class="flex items-center gap-2"><span class="chart-key" style="background: {{ $colors[$i] }}"></span>{{ $name }}</li>@endforeach</ul>@endif
    <div class="mt-5">
        <div class="chart-plot" tabindex="0" role="slider" aria-label="{{ $title }}. {{ __('Use the arrow keys to read values.') }}" aria-valuemin="1" aria-valuemax="{{ count($labels) }}" aria-valuenow="{{ count($labels) }}" aria-valuetext="{{ end($labels) }}: {{ collect($series)->map(fn ($v, $n) => $n.' '.$format(end($v)))->implode(', ') }}">
            @foreach ($plot->ticks as $tick)<div class="chart-rule" style="bottom: {{ $plot->height($tick) }}%" aria-hidden="true"><span><bdi dir="ltr">{{ \App\Support\Design\Plot::short($tick / $scale) }}</bdi></span></div>@endforeach
            {{ $slot }}
            <div class="chart-tip" hidden></div>
        </div>
        <div class="chart-labels" aria-hidden="true" @if ($kind === 'line') data-points @endif>@foreach ($labels as $i => $label)@if ($kind === 'line')@if ($i % $keep === 0)<span style="inset-inline-start: {{ round($i / max(1, count($labels) - 1) * 100, 2) }}%">{{ $label }}</span>@endif @else<span>{{ $i % $keep === 0 ? $label : '' }}</span>@endif @endforeach</div>
    </div>
    <details class="mt-4"><summary class="link inline-block">{{ __('View as table') }}</summary>
        <div class="scroll mt-3" tabindex="0" role="region" aria-label="{{ $title }}"><table class="grid-table"><thead><tr><th scope="col">{{ __('Period') }}</th>@foreach (array_keys($series) as $i => $name)<th scope="col" class="num" data-color="{{ $colors[$i] }}">{{ $name }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($labels as $i => $label)<tr><th scope="row">{{ $label }}</th>@foreach ($series as $values)<td class="num"><bdi>{{ $format($values[$i]) }}</bdi></td>@endforeach</tr>@endforeach</tbody></table></div></details>
</figure>
