@props(['label', 'name', 'options', 'value' => null, 'hint' => null, 'error' => null])
@php
    $error ??= $errors->first($name) ?: null;
    $id = $attributes->get('id', 'f-'.$name);
@endphp
<x-ui.field :label="$label" :for="$id" :hint="$hint" :error="$error" :class="$attributes->get('class')">
    <div class="relative">
        <select id="{{ $id }}" name="{{ $name }}" @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif {{ $attributes->except(['id', 'class'])->class('input') }}>
            @foreach ($options as $key => $text)<option value="{{ $key }}" @selected((string) old($name, $value) === (string) $key)>{{ $text }}</option>@endforeach
        </select>
        <x-ui.icon name="chevron-down" class="pointer-events-none absolute end-3.5 top-3.5 size-5 text-ink-soft" />
    </div>
</x-ui.field>
