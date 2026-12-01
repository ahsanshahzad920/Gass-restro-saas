{{-- Section title: small orange eyebrow, H2, and (when centred) a short orange rule under it. --}}
<div @class(['hx-title', 'is-center' => $center ?? true])>
    <p class="hx-kicker">{{ $kicker }}</p>
    <h2 id="{{ $id }}" class="hx-h2">{{ $text }}</h2>
</div>
