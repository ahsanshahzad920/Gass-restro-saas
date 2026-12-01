{{-- An embedded map of the restaurant. With a Maps key the Embed API is used, otherwise the keyless embed. --}}
@php
    $branch = $catalog->branch();
    $query = $website->setting('map_query', $site) ?? trim(implode(', ', array_filter([$branch?->address_line1, $branch?->city, tenant()->name])));
    $key = $website->setting('maps_key', $site);
    $src = $key ? 'https://www.google.com/maps/embed/v1/place?key='.urlencode($key).'&q='.urlencode($query) : 'https://maps.google.com/maps?q='.urlencode($query).'&output=embed';
@endphp
@if ($query !== '')
    <iframe src="{{ $src }}" class="{{ $class ?? '' }} border-0" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="{{ __('Map: :place', ['place' => $query]) }}"></iframe>
@endif
