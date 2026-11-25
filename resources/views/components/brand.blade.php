@props(['name' => config('app.name'), 'light' => false])
<span {{ $attributes->class(['inline-flex items-center gap-2.5 font-display text-xl font-extrabold tracking-tight', 'text-white' => $light]) }}>
    {{-- A cloche over a table line. --}}
    <svg viewBox="0 0 40 40" class="size-9" aria-hidden="true">
        <rect width="40" height="40" rx="12" class="{{ $light ? 'fill-white/10' : 'fill-basil-700' }}" />
        <path d="M9 25a11 11 0 0 1 22 0Z" class="fill-marigold-500" />
        <circle cx="20" cy="11.5" r="2" class="fill-marigold-300" />
        <path d="M7.5 29h25" stroke="#fff" stroke-width="2.6" stroke-linecap="round" />
    </svg>
    {{ $name }}
</span>
