{{-- "Tonight at ..." — the weekly line-up. Today's night is outlined and badged; theme.js re-checks
     that against the restaurant's own clock, because these pages are cached HTML. --}}
@php
    $items = \App\Support\Website\SectionItems::for('events', $site);
    $zone = \App\Support\Website\SectionItems::now()->timezoneName;
@endphp
@if ($items !== [])
    <section class="ws-section ws-reveal" aria-labelledby="events-title" id="tonight">
        <div class="ws-container">
            @include('website.partials.heading', [
                'key' => 'events',
                'eyebrow' => __('What’s on'),
                'title' => __('Tonight at :name', ['name' => tenant()->name]),
            ])
            <ul class="ws-sb-strip">
                @foreach ($items as $item)
                    <li @class(['ws-sb-event', 'is-today' => $item['today']])
                        data-sb-window="event" data-sb-zone="{{ $zone }}" data-sb-days="{{ implode(',', $item['days']) }}"
                        data-sb-start="{{ $item['start'] }}" data-sb-end="{{ $item['end'] }}">
                        <div class="flex items-start justify-between gap-3">
                            @if ($item['icon'])<x-ui.icon :name="$item['icon']" class="size-7 text-[var(--ws-accent)]" />@endif
                            @if ($item['days'] !== [])
                                <span class="ws-sb-live ms-auto" data-sb-live @unless ($item['today']) hidden @endunless>
                                    <span class="ws-sb-live-dot" aria-hidden="true"></span>{{ __('Tonight') }}
                                </span>
                            @endif
                        </div>
                        <h3 class="mt-3 text-2xl font-normal">{{ $item['title'] }}</h3>
                        {{-- Only the chips the owner has actually filled in: no invented "Daily" on a row with no days. --}}
                        @if ($item['days'] !== [] || $item['start'] !== '')
                            <p class="mt-2 flex flex-wrap gap-1.5">
                                @if ($item['days'] !== [])<span class="ws-sb-num ws-sb-num-accent">{{ \App\Support\Website\SectionItems::days($item['days']) }}</span>@endif
                                @if ($clock = \App\Support\Website\SectionItems::window($item['start'], $item['end']))<span class="ws-sb-num">{{ $clock }}</span>@endif
                            </p>
                        @endif
                        @if ($item['text'] && ! str_contains(mb_strtolower($item['text']), mb_strtolower($item['title'])))<p class="mt-3 text-sm">{{ $item['text'] }}</p>@endif
                        @if ($item['link'])<a href="{{ $item['link'] }}" class="mt-4 inline-block font-semibold text-[var(--ws-accent)] underline">{{ __('More') }}</a>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
