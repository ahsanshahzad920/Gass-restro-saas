@props(['status'])
@php
    $tone = match ($status->value) {
        'active' => 'bg-primary-soft text-on-primary-soft',
        'pending_review', 'pending' => 'bg-accent-soft text-on-accent-soft',
        default => 'bg-danger-soft text-danger',
    };
@endphp
<span class="inline-block whitespace-nowrap rounded-full px-3 py-1 text-sm font-semibold {{ $tone }}">{{ $status->label() }}</span>
