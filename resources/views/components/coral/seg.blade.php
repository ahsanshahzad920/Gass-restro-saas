{{-- Segmented pill control bound to a Livewire property. $options: value => label. --}}
@props(['model', 'options', 'current', 'label'])
<div {{ $attributes->class(['c-seg']) }} role="group" aria-label="{{ $label }}">
    @foreach ($options as $value => $text)
        <button type="button" wire:click="$set('{{ $model }}', '{{ $value }}')" aria-pressed="{{ (string) $current === (string) $value ? 'true' : 'false' }}">{{ $text }}</button>
    @endforeach
</div>
