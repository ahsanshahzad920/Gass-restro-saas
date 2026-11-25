@props(['icon' => null, 'href' => null, 'danger' => false])
@if ($href)<a role="menuitem" tabindex="-1" href="{{ $href }}" {{ $attributes->class(['text-danger' => $danger]) }}>@if ($icon)<x-ui.icon :name="$icon" />@endif{{ $slot }}</a>
@else<button type="button" role="menuitem" tabindex="-1" {{ $attributes->class(['text-danger' => $danger]) }}>@if ($icon)<x-ui.icon :name="$icon" />@endif{{ $slot }}</button>@endif
