@php
    // Copy comes from the "service" landing section (Platform > Landing page) when set, else these defaults.
    $sv = $landing['service'] ?? [];
    $svIcons = [
        'utensils' => '<path d="M5 3v7a2 2 0 0 0 2 2h0a2 2 0 0 0 2-2V3"/><path d="M7 12v9"/><path d="M16 3c-1.5 0-2.5 2-2.5 5 0 2 .8 3 2 3.3V21"/>',
        'bag' => '<path d="M6 8h12l1 12H5zM9 8a3 3 0 0 1 6 0"/>',
        'scooter' => '<circle cx="6" cy="18" r="2"/><circle cx="18" cy="18" r="2"/><path d="M8 18h8M18 18l-3-9h-3M5 7h3l2 7"/>',
        'qr' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3M21 14v3M14 21h3M21 21v-3"/>',
    ];
    $svItems = $sv['items'] ?? [
        ['ic' => 'utensils', 't' => 'Dine-in', 'd' => 'Tables, guests and their orders stay together from seat to bill.'],
        ['ic' => 'bag', 't' => 'Pickup', 'd' => 'Customers order ahead and collect at the time you set.'],
        ['ic' => 'scooter', 't' => 'Delivery', 'd' => 'Delivery zones and fees, with live status for the customer.'],
        ['ic' => 'qr', 't' => 'QR ordering', 'd' => 'Guests scan the table code and order from your live menu.'],
    ];
    $svLink = $sv['link_url'] ?? '#features';
@endphp
<!-- BUILT FOR THE WAY YOU SERVE (formats from the "service" landing section) -->
<section class="sv-sec" aria-labelledby="sv-title">
  <div class="wrap">
    <div class="sv-panel rv">
      <div class="sv-intro">
        <h2 id="sv-title" class="sv-h2">Built for the way<br><span>you serve.</span></h2>
        <a class="sv-link" href="{{ $svLink }}">See how it works <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
      </div>
      @foreach ($svItems as $i => $it)
        <div class="sv-fmt" style="transition-delay:{{ $i * 70 }}ms">
          <svg class="sv-ic" viewBox="0 0 24 24" aria-hidden="true">{!! $svIcons[$it['ic'] ?? 'utensils'] ?? $svIcons['utensils'] !!}</svg>
          <h3 class="sv-ft">{{ $it['t'] ?? '' }}</h3>
          <p class="sv-fd">{{ $it['d'] ?? '' }}</p>
        </div>
      @endforeach
    </div>
  </div>
</section>
