<x-filament-panels::page>
    @php
        $steps = $this->steps();
        $done = collect($steps)->where('done', true)->count();
        $percent = (int) round($done / max(1, count($steps)) * 100);
    @endphp
    <section class="panel grid gap-4 p-6" aria-labelledby="progress-title">
        <h2 id="progress-title" class="text-lg font-bold">{{ __(':done of :total done', ['done' => $done, 'total' => count($steps)]) }}</h2>
        <x-ui.meter :label="__('Setup progress')" :value="$percent" :text="$percent.'%'" />
    </section>

    @php($open = collect($steps)->filter(fn ($s) => ! $s['done'])->values())
    @php($completed = collect($steps)->filter(fn ($s) => $s['done'])->values())
    <ol class="grid gap-3">
        @foreach ($open as $i => $s)
            <li class="panel flex flex-wrap items-center gap-4 p-5">
                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-[var(--card-tint)] font-bold text-[var(--text)]">{{ $i + 1 }}</span>
                <div class="min-w-0 grow">
                    <p class="font-semibold">{{ $s['label'] }} @if ($s['optional'] ?? false)<span class="text-sm font-normal text-ink-soft">({{ __('optional') }})</span>@endif</p>
                    <p class="text-sm text-ink-soft">{{ $s['text'] }}</p>
                </div>
                @if ($s['url'])
                    <x-filament::button tag="a" :href="$s['url']" color="gray" size="sm">{{ __('Open') }}</x-filament::button>
                @endif
            </li>
        @endforeach
    </ol>
    @if ($completed->isNotEmpty())
        <details class="panel p-5">
            <summary class="cursor-pointer font-semibold">{{ __('Completed (:n)', ['n' => $completed->count()]) }}</summary>
            <ul class="mt-3 grid gap-2">
                @foreach ($completed as $s)
                    <li class="flex items-center gap-3 text-sm"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-[var(--chip-pos-bg)] text-[var(--chip-pos-fg)]"><x-ui.icon name="check" class="size-4" /><span class="sr-only">{{ __('Done') }}</span></span>{{ $s['label'] }}</li>
                @endforeach
            </ul>
        </details>
    @endif
</x-filament-panels::page>
