@props(['label', 'name', 'type' => 'text', 'hint' => null, 'value' => null, 'bag' => 'default', 'suffix' => null])
@php
    $error = $errors->getBag($bag)->first($name);
    $id = $attributes->get('id', 'field-'.str_replace(['.', '[', ']'], '-', $name));
    $described = collect([$hint ? "$id-hint" : null, $error ? "$id-error" : null])->filter()->implode(' ');
@endphp
<div>
    <label for="{{ $id }}" class="mb-1.5 block font-semibold">{{ $label }}</label>
    <div class="{{ $suffix ? 'flex items-center gap-2' : '' }}">
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ $type === 'password' ? '' : old($name, $value) }}"
            @if ($described) aria-describedby="{{ $described }}" @endif aria-invalid="{{ $error ? 'true' : 'false' }}"
            {{ $attributes->except('id')->class('control') }}>
        @if ($suffix)
            <span class="shrink-0 text-ink-soft" dir="ltr">{{ $suffix }}</span>
        @endif
    </div>
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1.5 text-sm text-ink-soft">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1.5 text-sm font-medium text-beet-600">{{ $error }}</p>
    @endif
</div>
