{{-- The four things a guest wants on a phone, in one sticky strip: order, call, drive here, book a
     table. Each one is dropped when the restaurant has nothing behind it, and the strip itself goes
     away when fewer than two remain. The cart bar (website.partials.essentials) sits above it. --}}
@php
    $venue = app(\App\Support\Website\Venue::class);
    $actions = array_values(array_filter([
        ['label' => __('Order'), 'icon' => 'shopping-bag', 'url' => route('tenant.site.menu'), 'blank' => false],
        ($tel = $venue->tel($site)) ? ['label' => __('Call'), 'icon' => 'phone', 'url' => $tel, 'blank' => false] : null,
        ($dir = $venue->directions($site)) ? ['label' => __('Directions'), 'icon' => 'map-pin', 'url' => $dir, 'blank' => true] : null,
        \App\Filament\Restaurant\RestaurantResource::moduleOn('reservations')
            ? ['label' => __('Book'), 'icon' => 'calendar', 'url' => route('tenant.site.reservations'), 'blank' => false] : null,
    ]));
@endphp
@if (count($actions) > 1)
    <nav class="ws-sb-dock" aria-label="{{ __('Quick actions') }}">
        @foreach ($actions as $action)
            <a href="{{ $action['url'] }}" class="ws-sb-dock-btn" @if ($action['blank']) target="_blank" rel="noopener" @endif>
                <x-ui.icon :name="$action['icon']" class="size-5" />
                <span>{{ $action['label'] }}</span>
            </a>
        @endforeach
    </nav>
@endif
