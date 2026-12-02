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

    <ol class="grid gap-3">
        @foreach ($steps as $i => $s)
            <li class="panel flex flex-wrap items-center gap-4 p-5">
                <span @class(['grid size-9 shrink-0 place-items-center rounded-full font-bold', 'bg-success-600 text-white' => $s['done'], 'bg-gray-100 text-gray-700 dark:bg-white/10 dark:text-white' => ! $s['done']])>
                    @if ($s['done'])<x-ui.icon name="check" class="size-5" /><span class="sr-only">{{ __('Done') }}</span>@else{{ $i + 1 }}@endif
                </span>
                <div class="min-w-0 grow">
                    <p @class(['font-semibold', 'line-through opacity-70' => $s['done']])>{{ $s['label'] }} @if ($s['optional'] ?? false)<span class="text-sm font-normal text-ink-soft">({{ __('optional') }})</span>@endif</p>
                    <p class="text-sm text-ink-soft">{{ $s['text'] }}</p>
                </div>
                @if (! $s['done'] && $s['url'])
                    <x-filament::button tag="a" :href="$s['url']" color="gray" size="sm">{{ __('Open') }}</x-filament::button>
                @endif
            </li>
        @endforeach
    </ol>
</x-filament-panels::page>
