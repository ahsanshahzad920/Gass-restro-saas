{{-- Watch the game: the TV wall, and the fixtures the owner has written down. Each half appears on
     its own, and the band is skipped when the owner has filled in neither. --}}
@php
    $games = array_values(array_filter(
        \App\Support\Website\SectionItems::for('game_day', $site),
        fn (array $g): bool => $g['date'] === '' || $g['date'] >= \App\Support\Website\SectionItems::now()->format('Y-m-d'),
    ));
    $photo = $website->images('game_image', 'web', $site)[0] ?? null;
    $text = $website->heading('game_day', '', 'text', $site);
@endphp
@if ($games !== [] || $text !== '' || $photo)
    <section class="ws-section ws-alt ws-reveal" aria-labelledby="game_day-title" id="game-day">
        <div class="ws-container grid items-start gap-10 lg:grid-cols-2">
            <div>
                @include('website.partials.heading', [
                    'key' => 'game_day',
                    'eyebrow' => __('Every screen on'),
                    'title' => __('Watch the game'),
                ])
                @if ($text !== '')<p class="-mt-3 max-w-xl text-lg">{{ $text }}</p>@endif
                @if ($games !== [])
                    <h3 class="mt-8 text-xl">{{ $website->heading('game_day', __('Upcoming big games'), 'button', $site) }}</h3>
                    <ul class="ws-sb-taps mt-3">
                        @foreach ($games as $game)
                            <li class="ws-sb-tap">
                                @if ($game['date'])
                                    <span class="ws-sb-num ws-sb-num-accent">
                                        <time datetime="{{ $game['date'] }}">{{ \Carbon\CarbonImmutable::parse($game['date'])->isoFormat('ddd D MMM') }}</time>
                                    </span>
                                @endif
                                <span class="ws-sb-tap-name">{{ $game['title'] }}</span>
                                <span class="ws-sb-tap-rule" aria-hidden="true"></span>
                                @if ($game['meta'])<span class="text-sm">{{ $game['meta'] }}</span>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            @if ($photo)
                <div class="ws-sb-photo aspect-4/3 w-full">
                    <img src="{{ $photo['src'] }}" srcset="{{ $photo['srcset'] }}" sizes="(min-width: 1024px) 40rem, 100vw"
                         alt="{{ $photo['alt'] }}" loading="lazy" decoding="async" width="1280" height="960">
                </div>
            @endif
        </div>
    </section>
@endif
