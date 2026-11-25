@props(['label', 'name', 'hint' => null, 'multiple' => false])
<label class="drop"><x-ui.icon name="image-up" class="size-8" /><span class="font-semibold">{{ $label }}</span>@if ($hint)<span class="text-sm">{{ $hint }}</span>@endif
    <span class="text-sm font-semibold" data-drop-name></span><input type="file" name="{{ $name }}" class="sr-only" @if ($multiple) multiple @endif {{ $attributes }}></label>
