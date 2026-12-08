{{-- Section title: small caramel line above (the section's "small text"), serif heading. --}}
<div @class(['dz-title', 'is-center' => $center ?? true])>
    @if ($kicker ?? null)<p class="dz-kicker">{{ $kicker }}</p>@endif
    <h2 id="{{ $id }}" class="dz-h2">{{ $text }}</h2>
    @if ($intro ?? null)<p class="dz-intro">{{ $intro }}</p>@endif
</div>
