@props(['title' => null, 'aside' => null, 'level' => 2])
<section {{ $attributes->class('panel p-6') }}>
    @if ($title || $aside)
        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <h{{ $level }} class="text-xl font-bold">{{ $title }}</h{{ $level }}>
            @if ($aside)<div class="text-ink-soft">{{ $aside }}</div>@endif
        </div>
    @endif
    {{ $slot }}
</section>
