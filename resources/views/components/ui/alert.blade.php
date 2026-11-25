@props(['tone' => 'primary', 'title' => null, 'icon' => null])
@php
    $tones = ['primary' => ['bg-primary-soft text-on-primary-soft', 'circle-check'], 'accent' => ['bg-accent-soft text-on-accent-soft', 'info'], 'danger' => ['bg-danger-soft text-on-danger-soft', 'circle-alert']];
@endphp
<div role="{{ $tone === 'danger' ? 'alert' : 'status' }}" {{ $attributes->class(['flex gap-3 rounded-2xl px-4 py-3.5', $tones[$tone][0]]) }}>
    <x-ui.icon :name="$icon ?? $tones[$tone][1]" class="mt-0.5 size-5 shrink-0" />
    <div class="min-w-0">@if ($title)<p class="font-bold">{{ $title }}</p>@endif{{ $slot }}</div>
</div>
