@if ($text = $website->setting('promo_strip', $site) ?? $website->setting('promo_text', $site))
    <p class="ws-promo-strip">{{ $text }}</p>
@endif
