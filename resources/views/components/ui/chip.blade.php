@props(['tone' => 'neutral', 'shape' => 'ring'])
@php
    $tones = ['neutral' => 'bg-sunken text-ink', 'accent' => 'bg-accent-soft text-on-accent-soft', 'primary' => 'bg-primary-soft text-on-primary-soft', 'danger' => 'bg-danger-soft text-on-danger-soft'];
    $shapes = [
        'ring' => '<circle cx="6" cy="6" r="4.2" fill="none" stroke="currentColor" stroke-width="2.4"/>',
        'half' => '<circle cx="6" cy="6" r="4.6" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M6 1.4a4.6 4.6 0 0 1 0 9.2Z" fill="currentColor"/>',
        'tick' => '<path d="m1.5 6.5 3 3 6-7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>',
        'late' => '<path d="M6 1 11.4 11H.6Z" fill="currentColor"/>',
        'bar' => '<path d="M1.5 6h9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>',
        'dot' => '<circle cx="6" cy="6" r="4.6" fill="currentColor"/>',
    ];
@endphp
<span {{ $attributes->class(['chip', $tones[$tone]]) }}><svg viewBox="0 0 12 12" aria-hidden="true">{!! $shapes[$shape] !!}</svg>{{ $slot }}</span>
