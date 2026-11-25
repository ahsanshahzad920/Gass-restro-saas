@props(['id', 'label', 'icon' => 'ellipsis'])
<div {{ $attributes->class('relative inline-block') }}>
    <x-ui.button variant="quiet" :icon="$icon" :label="$label" data-menu aria-haspopup="menu" aria-expanded="false" aria-controls="{{ $id }}" />
    <div id="{{ $id }}" class="menu" role="menu" aria-label="{{ $label }}" hidden>{{ $slot }}</div>
</div>
