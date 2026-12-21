@php
    // Content comes from the "rush" landing section (Platform > Landing page) when set, else these defaults.
    $r = $landing['rush'] ?? [];
    $icons = [
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'hand' => '<path d="M8 13V5a2 2 0 0 1 4 0v5m0-1a2 2 0 0 1 4 0v2m0-1a2 2 0 0 1 4 0v3a6 6 0 0 1-6 6h-1.5a6 6 0 0 1-5-2.7L5.5 15a2 2 0 0 1 3.3-2.2L10 14"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    ];
    $rows = $r['rows'] ?? [
        ['ic' => 'bell', 't' => 'New orders, impossible to miss', 'd' => 'Sound and on-screen alerts the moment a website or QR order lands.'],
        ['ic' => 'hand', 't' => 'Built for touch', 'd' => 'Large, clear buttons that work on a tablet behind a busy counter.'],
        ['ic' => 'grid', 't' => 'Everything within reach', 'd' => 'Menu, customers, payments and order actions without digging through menus.'],
    ];
    $ctaLabel = $r['cta']['label'] ?? 'Explore the Dine In POS';
    $ctaUrl = $r['cta']['url'] ?? '#pricing';
@endphp
<!-- BUILT FOR THE RUSH (rows/CTA from the "rush" landing section; reuses the flow lightbox) -->
<section class="sec" id="rush" aria-labelledby="br-title">
  <div class="wrap">
    <h2 id="br-title" class="br-head rv">Built for <span>the rush.</span></h2>
    <div class="br-body rv">
      <div class="br-frame">
        <div class="br-screen">
          <div class="br-ph"><div class="fw-ph"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg><span>POS &amp; order inbox</span></div></div>
          <img src="/images/rush/pos.webp" alt="Dine In POS showing the menu, current order and table map" loading="lazy">
          <button class="br-exp" id="br-exp" type="button" aria-label="View POS screenshot full size"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 3H3v6M15 3h6v6M9 21H3v-6M15 21h6v-6"/></svg></button>
        </div>
      </div>
      <div class="br-list">
        @foreach ($rows as $row)
          <div class="br-row"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$row['ic'] ?? 'bell'] ?? $icons['bell'] !!}</svg><div><h3>{{ $row['t'] ?? '' }}</h3><p>{{ $row['d'] ?? '' }}</p></div></div>
        @endforeach
        <a class="br-cta" href="{{ $ctaUrl }}">{{ $ctaLabel }} <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
      </div>
    </div>
  </div>
</section>
