@props(['percent', 'value', 'label'])
{{-- The cloche. $percent of the current service is over. --}}
<svg viewBox="0 0 220 128" {{ $attributes->class('w-full') }} role="img" aria-label="{{ $value }} {{ $label }}">
    <circle cx="110" cy="13" r="8" fill="var(--color-accent)" />
    <path d="M24 112a86 86 0 0 1 172 0" fill="none" stroke="var(--color-line)" stroke-width="16" stroke-linecap="round" />
    @if ($percent > 0)<path d="M24 112a86 86 0 0 1 172 0" fill="none" stroke="var(--color-accent)" stroke-width="16" stroke-linecap="round" pathLength="100" stroke-dasharray="{{ min(100, $percent) }} 200" />@endif
    <path d="M8 124h204" stroke="var(--color-ink)" stroke-width="5" stroke-linecap="round" />
    <text x="110" y="78" text-anchor="middle" fill="var(--color-ink)" font-family="var(--font-display)" font-size="30" font-weight="800">{{ $value }}</text>
    <text x="110" y="101" text-anchor="middle" fill="var(--color-ink-soft)" font-size="15" font-weight="500">{{ $label }}</text>
</svg>
