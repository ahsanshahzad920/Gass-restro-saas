{{-- Label, hint and error around any control. The control reads $attributes from the slot's scope. --}}
@props(['label', 'for', 'hint' => null, 'error' => null, 'optional' => false])
<div {{ $attributes }}>
    <label for="{{ $for }}" class="mb-1.5 block font-semibold">{{ $label }}@if ($optional) <span class="font-normal text-ink-soft">({{ __('optional') }})</span>@endif</label>
    {{ $slot }}
    @if ($hint)<p id="{{ $for }}-hint" class="mt-1.5 text-sm text-ink-soft">{{ $hint }}</p>@endif
    @if ($error)<p id="{{ $for }}-error" class="mt-1.5 flex items-center gap-1.5 text-sm font-medium text-danger"><x-ui.icon name="circle-alert" class="size-4 shrink-0" />{{ $error }}</p>@endif
</div>
