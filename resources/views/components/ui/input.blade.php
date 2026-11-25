@props(['label', 'name', 'hint' => null, 'error' => null, 'optional' => false, 'value' => null, 'prefix' => null, 'suffix' => null, 'type' => 'text', 'rows' => null, 'bag' => 'default'])
@php
    $error ??= $errors->getBag($bag)->first($name) ?: null;
    $id = $attributes->get('id', 'f-'.str_replace(['[', ']', '.'], '-', $name));
    $described = trim(($hint ? "$id-hint " : '').($error ? "$id-error" : ''));
    $shared = $attributes->except(['id', 'class'])->merge(array_filter(['aria-describedby' => $described, 'aria-invalid' => $error ? 'true' : null]));
    $current = $type === 'password' ? '' : old($name, $value);
@endphp
<x-ui.field :label="$label" :for="$id" :hint="$hint" :error="$error" :optional="$optional" :class="$attributes->get('class')">
    @if ($rows)
        <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" {{ $shared->class('input') }}>{{ $current }}</textarea>
    @elseif ($prefix || $suffix)
        <div class="flex items-stretch">
            @if ($prefix)<span class="grid shrink-0 place-items-center rounded-s-control border border-e-0 border-line-strong bg-sunken px-3.5 text-ink-soft" aria-hidden="true">{{ $prefix }}</span>@endif
            <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ $current }}" {{ $shared->class(['input min-w-0', 'rounded-s-none!' => $prefix, 'rounded-e-none!' => $suffix]) }}>
            @if ($suffix)<span class="grid shrink-0 place-items-center rounded-e-control border border-s-0 border-line-strong bg-sunken px-3.5 text-ink-soft" dir="ltr">{{ $suffix }}</span>@endif
        </div>
    @else
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ $current }}" {{ $shared->class('input') }}>
    @endif
</x-ui.field>
