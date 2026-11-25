@props(['name', 'checked' => false, 'value' => 1])
<label class="flex items-start gap-3"><input type="checkbox" name="{{ $name }}" value="{{ $value }}" @checked($checked) {{ $attributes->class('tick mt-0.5') }}><span class="min-w-0">{{ $slot }}</span></label>
