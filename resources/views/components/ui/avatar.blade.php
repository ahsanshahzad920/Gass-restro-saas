@props(['name', 'src' => null, 'size' => 'size-10'])
@php($initials = collect(preg_split('/\s+/u', trim($name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode(''))
@if ($src)<img src="{{ $src }}" alt="" {{ $attributes->class([$size, 'shrink-0 rounded-full object-cover']) }}>
@else<span aria-hidden="true" {{ $attributes->class([$size, 'grid shrink-0 place-items-center rounded-full bg-accent-soft text-sm font-bold text-on-accent-soft']) }}>{{ $initials }}</span>@endif
