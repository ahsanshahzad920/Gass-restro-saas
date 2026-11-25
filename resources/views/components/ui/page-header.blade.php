@props(['title', 'sub' => null])
<div {{ $attributes->class('flex flex-wrap items-end justify-between gap-4') }}>
    <div class="min-w-0"><h1 class="break-words text-3xl font-extrabold sm:text-4xl">{{ $title }}</h1>@if ($sub)<p class="mt-2 text-ink-soft">{{ $sub }}</p>@endif</div>
    @isset($actions)<div class="flex flex-wrap gap-3">{{ $actions }}</div>@endisset
</div>
