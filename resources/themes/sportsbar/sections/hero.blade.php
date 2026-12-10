{{-- Hero. A background video when one is uploaded and the visitor's device and settings welcome it:
     the <video> carries no src until theme.js decides, so a phone, a data saver or reduced motion
     downloads the poster frame and nothing else. With no video it is the hero image, and with
     neither it is the neon headline on the dark room. --}}
@php
    $venue = app(\App\Support\Website\Venue::class);
    $video = $website->flag('hero_video_on', true, $site) ? $site->getFirstMedia('hero_video') : null;
    $poster = ($website->images('hero_poster', 'web', $site)[0] ?? null)
        ?? ($website->images('hero', 'web', $site)[0] ?? null);
    // No owner-set hero: borrow the restaurant's strongest ambience shot (first by the owner's gallery order).
    $poster ??= $website->galleryHero('web');
    $headline = $website->heading('hero', $website->copy('hero_headline', $site), 'heading', $site);
    $subtext = $website->heading('hero', $website->copy('hero_subtext', $site), 'text', $site);
    $reservations = \App\Filament\Restaurant\RestaurantResource::moduleOn('reservations');
@endphp
<section class="ws-sb-hero" aria-labelledby="hero-title" @if ($video) data-sb-video="off" @endif>
    <div class="ws-sb-hero-media" aria-hidden="true">
        @if ($video)
            <video muted loop playsinline preload="none" data-src="{{ $video->getUrl() }}"
                   @if ($poster) poster="{{ $poster['src'] }}" @endif></video>
        @elseif ($poster)
            <img src="{{ $poster['src'] }}" @if ($poster['srcset'] ?? '') srcset="{{ $poster['srcset'] }}" sizes="100vw" @endif alt="" fetchpriority="high" width="1920" height="1080">
        @endif
    </div>
    <div class="ws-container grid items-center gap-7 py-20 md:py-28 lg:py-36">
        <div class="max-w-3xl">
            @if ($eyebrow = $website->heading('hero', '', 'subheading', $site))
                <p class="ws-eyebrow">{{ $eyebrow }}</p>
            @endif
            <h1 id="hero-title" class="ws-sb-h1 ws-sb-neon mt-2 font-normal">{{ $headline }}</h1>
            @if ($subtext)<p class="mt-5 max-w-xl text-lg text-white/85">{{ $subtext }}</p>@endif
            <div class="mt-9 flex flex-wrap gap-3">
                <a href="{{ $website->link('hero', route('tenant.site.menu'), 'link', $site) }}" class="ws-btn ws-btn-solid">
                    {{ $website->heading('hero', __('Order now'), 'button', $site) }}
                </a>
                @if ($reservations)
                    <a href="{{ $website->link('hero', route('tenant.site.reservations'), 'link2', $site) }}" class="ws-btn ws-btn-outline">
                        {{ $website->heading('hero', __('Book a table'), 'button2', $site) }}
                    </a>
                @endif
                {{-- On a phone, calling and driving over beat reading on. --}}
                @if ($tel = $venue->tel($site))
                    <a href="{{ $tel }}" class="ws-btn ws-btn-outline lg:hidden"><x-ui.icon name="phone" class="size-4" />{{ __('Call') }}</a>
                @endif
                @if ($dir = $venue->directions($site))
                    <a href="{{ $dir }}" target="_blank" rel="noopener" class="ws-btn ws-btn-outline lg:hidden"><x-ui.icon name="map-pin" class="size-4" />{{ __('Directions') }}</a>
                @endif
            </div>
        </div>
    </div>
    @if ($video)
        {{-- One button, two icons: CSS shows the one that matches the state theme.js records. --}}
        <button type="button" class="ws-sb-videobtn" data-sb-videobtn aria-pressed="false">
            <span class="sr-only">{{ __('Pause or play the background video') }}</span>
            <x-ui.icon name="pause" class="ws-sb-icon-pause size-5" />
            <x-ui.icon name="play" class="ws-sb-icon-play size-5" />
        </button>
    @endif
</section>
