@props(['status'])
@php
    $tone = match ($status->value) {
        'active' => 'bg-basil-100 text-basil-900',
        'pending_review', 'pending' => 'bg-marigold-100 text-marigold-900',
        default => 'bg-beet-50 text-beet-800',
    };
@endphp
<span class="inline-block whitespace-nowrap rounded-full px-3 py-1 text-sm font-semibold {{ $tone }}">{{ $status->label() }}</span>
