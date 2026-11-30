<div class="grid gap-8">
    <header>
        <h1 class="text-4xl font-extrabold">{{ tenant()->name }}</h1>
        @if ($diningTable)
            <p class="mt-2 text-lg text-ink-soft">{{ __('Ordering for table :name', ['name' => $diningTable->name]) }}</p>
        @endif
    </header>

    @forelse ($sections as $section)
        <section aria-labelledby="cat-{{ $section['category']->id }}">
            <h2 id="cat-{{ $section['category']->id }}" class="text-2xl font-bold">{{ $section['category']->name }}</h2>
            <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach ($section['items'] as $item)
                    <li class="panel flex items-start justify-between gap-4 p-4">
                        <div class="min-w-0">
                            <p class="font-bold">{{ $item->name }}</p>
                            @if ($item->description)<p class="text-ink-soft">{{ $item->description }}</p>@endif
                            @if ($item->sold_out_until?->isFuture())<p class="pill mt-1">{{ __('Sold out') }}</p>@endif
                        </div>
                        <x-money :minor="$item->price_minor" :format="AppSupportMoneyMoneyFormat::for(tenant())" class="shrink-0 font-bold" />
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <p class="text-ink-soft">{{ __('Nothing is being served right now. Please ask a member of staff.') }}</p>
    @endforelse
</div>
