@php($names = $catalog->items()->take(10)->pluck('name'))
@if ($names->isNotEmpty())
    <div class="ws-marquee" aria-hidden="true"><div class="ws-marquee-track">@for ($r = 0; $r < 2; $r++)@foreach ($names as $name)<span>{{ $name }}</span><span class="ws-marquee-dot">✦</span>@endforeach @endfor</div></div>
@endif
