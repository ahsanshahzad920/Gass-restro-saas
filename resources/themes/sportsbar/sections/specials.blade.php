{{-- Specials and happy hour. A special inside its day and time window right now wears an ON NOW
     badge; theme.js re-decides that every minute in the restaurant's time zone, so a cached page
     does not keep claiming a window that has closed. A special can point at a dish or a category. --}}
@php
    $items = \App\Support\Website\SectionItems::for('specials', $site);
    $zone = \App\Support\Website\SectionItems::now()->timezoneName;
@endphp
@if ($items !== [])
    <section class="ws-section ws-alt ws-sb-angle ws-reveal" aria-labelledby="specials-title" id="specials">
        <div class="ws-container">
            @include('website.partials.heading', [
                'key' => 'specials',
                'eyebrow' => __('Deals'),
                'title' => __('Specials & happy hour'),
            ])
            <ul class="ws-sb-strip">
                @foreach ($items as $item)
                    @php($dish = $catalog->find($item['item_id']))
                    <li @class(['ws-sb-special', 'is-now' => $item['now']])
                        data-sb-window="special" data-sb-zone="{{ $zone }}" data-sb-days="{{ implode(',', $item['days']) }}"
                        data-sb-start="{{ $item['start'] }}" data-sb-end="{{ $item['end'] }}">
                        <div class="flex items-start justify-between gap-3">
                            <h3 class="text-2xl font-normal">{{ $item['title'] }}</h3>
                            <span class="ws-sb-live shrink-0" data-sb-live @unless ($item['now']) hidden @endunless>
                                <span class="ws-sb-live-dot" aria-hidden="true"></span>{{ __('On now') }}
                            </span>
                        </div>
                        <p class="mt-3 flex flex-wrap gap-1.5">
                            @if ($item['price'])<span class="ws-sb-num">{{ $item['price'] }}</span>@endif
                            <span class="ws-sb-num ws-sb-num-accent">{{ \App\Support\Website\SectionItems::days($item['days']) }}</span>
                            @if ($clock = \App\Support\Website\SectionItems::window($item['start'], $item['end']))<span class="ws-sb-num">{{ $clock }}</span>@endif
                        </p>
                        {{-- A description that only restates the title adds nothing; the chips already carry the detail. --}}
                        @if ($item['text'] && ! str_contains(mb_strtolower($item['text']), mb_strtolower($item['title'])))<p class="mt-3 text-sm">{{ $item['text'] }}</p>@endif
                        @if ($dish)
                            <a href="{{ route('tenant.site.menu') }}#item-{{ $dish->id }}" class="mt-4 inline-block font-semibold text-[var(--ws-accent)] underline">{{ $dish->name }}</a>
                        @elseif ($item['link'])
                            <a href="{{ $item['link'] }}" class="mt-4 inline-block font-semibold text-[var(--ws-accent)] underline">{{ __('See the menu') }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
