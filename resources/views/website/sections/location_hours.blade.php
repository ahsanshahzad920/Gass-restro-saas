@php
    $branch = $catalog->branch();
    $hours = \App\Support\Website\Hours::state($branch);
    $days = [1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday')];
    $phone = $website->setting('phone', $site) ?? $branch?->phone;
    $address = $website->setting('address', $site) ?? trim(implode(', ', array_filter([$branch?->address_line1, $branch?->city])));
@endphp
<section class="ws-section ws-location ws-reveal" aria-labelledby="location_hours-title" id="visit">
    <div class="ws-container grid gap-8 lg:grid-cols-2">
        <div>
            <p class="ws-eyebrow">{{ $website->heading('location_hours', __('Visit us'), 'subheading', $site) }}</p>
            <h2 id="location_hours-title" class="ws-title mt-1">{{ $website->heading('location_hours', __('Location & hours'), 'heading', $site) }}</h2>
            <div class="mt-3">@include('website.partials.open-badge')</div>
            @if ($address)<p class="mt-5 flex gap-2"><x-ui.icon name="map-pin" class="size-5 shrink-0" />{{ $address }}</p>@endif
            @if ($phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}" class="ws-btn ws-btn-outline mt-4"><x-ui.icon name="phone" class="size-4" />{{ __('Call :phone', ['phone' => $phone]) }}</a>@endif
            <table class="ws-hours mt-6 w-full max-w-md">
                <caption class="sr-only">{{ __('Opening hours') }}</caption>
                <tbody>
                    @foreach ($days as $n => $day)
                        <tr @class(['is-today' => $n === $hours['today']]) @if ($n === $hours['today']) aria-current="date" @endif>
                            <th scope="row" class="py-1.5 text-start font-medium">{{ $day }}@if ($n === $hours['today']) <span class="text-xs">({{ __('today') }})</span>@endif</th>
                            <td class="py-1.5 text-end tabular-nums">{{ ($slots = $hours['week']->get($n)) ? $slots->map(fn ($h) => substr($h->opens_at, 0, 5).'–'.substr($h->closes_at, 0, 5))->implode(', ') : __('Closed') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('website.partials.map', ['class' => 'min-h-80 h-full w-full rounded-[var(--ws-radius-lg)]'])
    </div>
</section>
