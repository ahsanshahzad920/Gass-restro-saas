{{-- A lazy WebP image, or our own plate illustration when nothing is uploaded. --}}
@php($src = $src ?? null)
@if ($src)
    <img src="{{ $src }}" alt="{{ $alt ?? '' }}" loading="{{ ($eager ?? false) ? 'eager' : 'lazy' }}" decoding="async" @if ($eager ?? false) fetchpriority="high" @endif class="{{ $class ?? '' }}" width="{{ $w ?? 640 }}" height="{{ $h ?? 480 }}">
@else
    <svg viewBox="0 0 400 300" role="img" aria-label="{{ $alt ?? '' }}" class="{{ $class ?? '' }}" preserveAspectRatio="xMidYMid slice">
        <rect width="400" height="300" fill="var(--color-primary-soft)" />
        <circle cx="200" cy="160" r="104" fill="var(--color-card, #fff)" />
        <circle cx="200" cy="160" r="78" fill="var(--ws-primary)" opacity=".85" />
        <circle cx="176" cy="142" r="18" fill="var(--ws-accent)" />
        <circle cx="224" cy="170" r="22" fill="var(--color-card, #fff)" opacity=".55" />
        <circle cx="196" cy="190" r="10" fill="var(--ws-accent)" opacity=".8" />
        <path d="M168 52c-8 10 8 16 0 26M200 46c-8 10 8 16 0 26M232 52c-8 10 8 16 0 26" fill="none" stroke="var(--ws-primary)" stroke-width="5" stroke-linecap="round" opacity=".5" />
    </svg>
@endif
