@props(['variant' => 'primary', 'href' => null, 'type' => 'button', 'icon' => null, 'busy' => false, 'label' => null, 'small' => false])
@php
    $class = \Illuminate\Support\Arr::toCssClasses(['btn', "btn-$variant", 'btn-small' => $small, 'btn-icon' => $label !== null]);
@endphp
@if ($href)
    <a href="{{ $href }}" @if ($label) aria-label="{{ $label }}" @endif {{ $attributes->class($class) }}>@if ($icon)<x-ui.icon :name="$icon" class="size-5 shrink-0" />@endif{{ $slot }}</a>
@else
    <button type="{{ $type }}" @if ($label) aria-label="{{ $label }}" @endif @if ($busy) aria-busy="true" aria-disabled="true" @endif {{ $attributes->class($class) }}>@if ($busy)<x-ui.icon name="loader-circle" class="spin size-5 shrink-0" />@elseif ($icon)<x-ui.icon :name="$icon" class="size-5 shrink-0" />@endif{{ $slot }}</button>
@endif
