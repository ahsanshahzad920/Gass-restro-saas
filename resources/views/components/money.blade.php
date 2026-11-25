@props(['minor', 'format'])
<bdi {{ $attributes->class('whitespace-nowrap tabular-nums') }}>{{ $format->format($minor) }}</bdi>
