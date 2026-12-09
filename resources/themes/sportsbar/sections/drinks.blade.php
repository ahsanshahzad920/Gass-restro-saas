{{-- Drinks and beers on tap: a price list the owner keeps by hand, because taps change faster than
     a menu does. With no rows it falls back to the one line that is always true. --}}
@php
    $items = \App\Support\Website\SectionItems::for('drinks', $site);
    $note = $website->heading('drinks', '', 'text', $site);
@endphp
@if ($items !== [] || $note !== '')
    <section class="ws-section ws-reveal" aria-labelledby="drinks-title" id="drinks">
        <div class="ws-container">
            @include('website.partials.heading', [
                'key' => 'drinks',
                'eyebrow' => __('The bar'),
                'title' => __('On tap'),
            ])
            @if ($items === [])
                <p class="max-w-2xl text-lg">{{ $note }}</p>
            @else
                @if ($note !== '')<p class="-mt-3 mb-6 max-w-2xl">{{ $note }}</p>@endif
                <ul class="ws-sb-taps grid gap-x-10 sm:grid-cols-2">
                    @foreach ($items as $item)
                        <li class="ws-sb-tap">
                            <span class="ws-sb-tap-name">{{ $item['title'] }}</span>
                            <span class="ws-sb-tap-rule" aria-hidden="true"></span>
                            @if ($item['meta'])<span class="text-sm">{{ $item['meta'] }}</span>@endif
                            @if ($item['price'])<span class="ws-sb-num">{{ $item['price'] }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
@endif
