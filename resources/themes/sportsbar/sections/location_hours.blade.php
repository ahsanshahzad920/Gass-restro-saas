{{-- Visit us. Hours are written the way the restaurant's own guests read a clock (12-hour in the
     US, 24-hour elsewhere), and when the branch has no coordinates yet the map's half is a
     directions card rather than an empty column. --}}
@php
    $venue = app(\App\Support\Website\Venue::class);
    $branch = $venue->branch();
    $hours = \App\Support\Website\Hours::state($branch);
    $days = [1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday')];
    $clock = fn (string $time): string => \App\Support\Website\SectionItems::clock(substr($time, 0, 5));
    $hasMap = $branch?->latitude !== null && $branch?->longitude !== null
        && ((float) $branch->latitude !== 0.0 || (float) $branch->longitude !== 0.0);
@endphp
<section class="ws-section ws-location ws-reveal" aria-labelledby="location_hours-title" id="visit">
    <div class="ws-container grid gap-8 lg:grid-cols-2">
        <div>
            <p class="ws-eyebrow">{{ $website->heading('location_hours', __('Visit us'), 'subheading', $site) }}</p>
            <h2 id="location_hours-title" class="ws-title mt-1">{{ $website->heading('location_hours', __('Location & hours'), 'heading', $site) }}</h2>
            <div class="mt-3">@include('website.partials.open-badge')</div>
            @if ($address = $venue->address($site))
                <p class="mt-5 flex gap-2"><x-ui.icon name="map-pin" class="size-5 shrink-0" />{{ $address }}</p>
            @endif
            <div class="mt-4 flex flex-wrap gap-3">
                @if ($tel = $venue->tel($site))
                    <a href="{{ $tel }}" class="ws-btn ws-btn-outline"><x-ui.icon name="phone" class="size-4" />{{ __('Call :phone', ['phone' => $venue->phone($site)]) }}</a>
                @endif
                @if ($email = $venue->email($site))
                    <a href="mailto:{{ $email }}" class="ws-btn ws-btn-outline"><x-ui.icon name="mail" class="size-4" />{{ __('Email us') }}</a>
                @endif
            </div>
            <table class="ws-hours mt-6 w-full max-w-md">
                <caption class="sr-only">{{ __('Opening hours') }}</caption>
                <tbody>
                    @foreach ($days as $n => $day)
                        <tr @class(['is-today' => $n === $hours['today']]) @if ($n === $hours['today']) aria-current="date" @endif>
                            <th scope="row" class="py-1.5 text-start font-medium">{{ $day }}@if ($n === $hours['today']) <span class="text-xs">({{ __('today') }})</span>@endif</th>
                            <td class="py-1.5 text-end tabular-nums">{{ ($slots = $hours['week']->get($n)) ? $slots->map(fn ($h) => $clock($h->opens_at).'–'.$clock($h->closes_at))->implode(', ') : __('Closed') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="mt-6">@include('website.partials.socials')</div>
        </div>
        @if ($hasMap)
            @include('website.partials.map', ['class' => 'min-h-80 h-full w-full rounded-[var(--ws-radius-lg)]'])
        @else
            <div class="ws-sb-nomap">
                <svg viewBox="0 0 120 90" class="w-40" fill="none" aria-hidden="true">
                    <path d="M6 70 L38 14 L62 54 L80 28 L114 70 Z" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round" opacity=".35" />
                    <path d="M4 78 H116" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" opacity=".5" />
                    <circle cx="60" cy="34" r="11" fill="currentColor" opacity=".9" />
                    <path d="M60 45 L54 34 h12 z" fill="currentColor" opacity=".9" />
                    <circle cx="60" cy="33" r="4" fill="#0e0e10" />
                </svg>
                <p class="text-lg text-white">{{ __('Find us in :city', ['city' => $branch?->city ?: tenant()->name]) }}</p>
                @if ($dir = $venue->directions($site))
                    <a href="{{ $dir }}" target="_blank" rel="noopener" class="ws-btn ws-btn-solid"><x-ui.icon name="map-pin" class="size-4" />{{ __('Get directions') }}</a>
                @endif
                <p class="text-sm">{{ __('The map appears here once the branch address has been placed on it.') }}</p>
            </div>
        @endif
    </div>
</section>
