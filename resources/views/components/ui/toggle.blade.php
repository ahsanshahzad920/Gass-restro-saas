@props(['label', 'name', 'checked' => false, 'hint' => null])
<div>
    <label class="flex items-center gap-3 font-semibold"><input type="checkbox" role="switch" name="{{ $name }}" value="1" @checked($checked) {{ $attributes->class('toggle') }} @if ($hint) aria-describedby="t-{{ $name }}" @endif>{{ $label }}</label>
    @if ($hint)<p id="t-{{ $name }}" class="ms-[3.85rem] text-sm text-ink-soft">{{ $hint }}</p>@endif
</div>
