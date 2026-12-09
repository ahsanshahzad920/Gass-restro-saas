{{-- "Pick your sauce": the option groups of one dish, shown as chips. Wings and their sauces are the
     usual case, but any dish with option groups works. The owner can name the dish in
     Website → Sections; otherwise the dish with the most options wins. No option groups anywhere on
     the menu means no section. --}}
@php
    $picked = $catalog->find((int) $website->setting('byo_item_id', $site));
    $withOptions = fn ($item) => $catalog->modalData($item)['groups'] !== [];
    $item = $picked !== null && $withOptions($picked)
        ? $picked
        : $catalog->items()->filter($withOptions)
            ->sortByDesc(fn ($i): int => collect($catalog->modalData($i)['groups'])->sum(fn (array $g): int => count($g['options'])))
            ->first();
    $groups = $item !== null ? $catalog->modalData($item)['groups'] : [];
@endphp
@if ($groups !== [])
    <section class="ws-section ws-alt ws-sb-angle ws-sb-stripes ws-reveal" aria-labelledby="build_your_own-title" id="build">
        <div class="ws-container">
            @include('website.partials.heading', [
                'key' => 'build_your_own',
                'eyebrow' => __('Your way'),
                'title' => __('Build your order'),
            ])
            <div class="grid items-start gap-8 lg:grid-cols-[1fr_20rem]">
                <div>
                    <h3 class="text-2xl font-normal">{{ $item->name }}</h3>
                    @if ($item->description)<p class="mt-2 max-w-xl">{{ $item->description }}</p>@endif
                    @foreach ($groups as $group)
                        <div class="mt-6">
                            <p class="ws-eyebrow text-xs">{{ $group['name'] }}</p>
                            <ul class="mt-2 flex flex-wrap gap-2">
                                @foreach ($group['options'] as $option)
                                    <li class="ws-chip">
                                        {{ $option['name'] }}
                                        @if ($option['price'] > 0)<span class="ws-sb-num ms-1.5">+{{ $catalog->price($option['price']) }}</span>@endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
                <div class="ws-card grid gap-4 p-6">
                    <p class="ws-sb-num text-lg">{{ $catalog->price($item->price_minor) }}</p>
                    <a href="{{ $catalog->addUrl($item) }}" class="ws-btn ws-btn-solid">{{ __('Pick yours') }}</a>
                    <a href="{{ route('tenant.site.menu') }}" class="ws-btn ws-btn-outline">{{ __('See the full menu') }}</a>
                </div>
            </div>
        </div>
    </section>
@endif
