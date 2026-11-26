@props(['groups', 'gauge' => null, 'place' => null, 'person' => null])
<div {{ $attributes->class('side') }}>
    @if ($gauge)<div class="px-2 pt-1"><x-nav.gauge :percent="$gauge['percent']" :value="$gauge['value']" :label="$gauge['label']" /></div>@endif
    <button type="button" data-palette-open class="btn btn-quiet mt-4 justify-start! px-4! font-medium! whitespace-nowrap text-ink-soft!"><x-ui.icon name="search" class="size-4" />{{ __('Find or go to') }}<kbd class="ms-auto whitespace-nowrap rounded-md border border-line bg-sunken px-1.5 text-xs" dir="ltr">Ctrl K</kbd></button>
    <nav aria-label="{{ __('Main') }}" class="mt-4 grid gap-0.5">
        @foreach ($groups as $group)
            @unless ($loop->first)<hr class="mx-4 my-2.5 border-line">@endunless
            @foreach ($group as $item)
                <a class="side-link" href="{{ $item['url'] }}" @if ($item['active'] ?? false) aria-current="page" @endif><x-ui.icon :name="$item['icon']" class="size-5 shrink-0" /><span>{{ $item['label'] }}</span>@isset($item['count'])<b><span class="sr-only">, </span>{{ $item['count'] }}<span class="sr-only"> {{ $item['countLabel'] ?? '' }}</span></b>@endisset</a>
            @endforeach
        @endforeach
    </nav>
    @if ($place)<div class="mt-6 flex items-center gap-3 rounded-2xl bg-card p-3"><x-ui.avatar :name="$person" /><p class="min-w-0 leading-tight"><span class="block truncate font-semibold">{{ $place }}</span><span class="block truncate text-sm text-ink-soft">{{ $person }}</span></p></div>@endif
</div>
