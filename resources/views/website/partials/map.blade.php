{{-- The restaurant on a map, from the main branch's coordinates (Back office → Branches). With a Google Maps key
     the Embed API is used, otherwise OpenStreetMap (no key needed). "Open in Maps" for directions. Hidden without coordinates. --}}
@php
    $branch = $catalog->branch();
    $lat = $branch?->latitude !== null ? (float) $branch->latitude : null;
    $lng = $branch?->longitude !== null ? (float) $branch->longitude : null;
    $key = $website->setting('maps_key', $site);
    $place = trim(implode(', ', array_filter([$branch?->address_line1, $branch?->city]))) ?: tenant()->name;
@endphp
@if ($lat !== null && $lng !== null && ($lat != 0.0 || $lng != 0.0))
    @php
        $src = $key
            ? 'https://www.google.com/maps/embed/v1/place?key='.urlencode($key).'&q='.$lat.','.$lng.'&zoom=15'
            : 'https://www.openstreetmap.org/export/embed.html?bbox='.($lng - 0.008).'%2C'.($lat - 0.005).'%2C'.($lng + 0.008).'%2C'.($lat + 0.005).'&layer=mapnik&marker='.$lat.'%2C'.$lng;
        $open = 'https://www.google.com/maps/search/?api=1&query='.$lat.','.$lng;
    @endphp
    <figure class="ws-map {{ $class ?? '' }}">
        <iframe src="{{ $src }}" class="ws-map-frame" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="{{ __('Map: :place', ['place' => $place]) }}"></iframe>
        <figcaption class="ws-map-bar"><span class="min-w-0 truncate"><x-ui.icon name="map-pin" class="size-4" />{{ $place }}</span>
            <a href="{{ $open }}" target="_blank" rel="noopener" class="ws-map-open">{{ __('Open in Maps') }}</a></figcaption>
    </figure>
@endif
