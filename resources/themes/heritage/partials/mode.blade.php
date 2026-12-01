{{-- Pickup / Delivery / Dine-in. $style: pills (wide screens) or drop (compact "Pickup ▾"). The choice is
     remembered on this device and every switch on the page follows it. --}}
@php
    $uber = $website->setting('ubereats_url', $site);
    $door = $website->setting('doordash_url', $site);
    $modes = ['pickup' => __('Pickup'), 'delivery' => __('Delivery'), 'dinein' => __('Dine-in')];
@endphp
<div class="hx-mode {{ $class ?? '' }}" x-data="wsMode()" @keydown.escape="open = false" @click.outside="open = false">
    @if (($style ?? 'pills') === 'pills')
        <div class="hx-mode-pills" role="group" aria-label="{{ __('How would you like your order?') }}">
            @foreach ($modes as $key => $label)<button type="button" :aria-pressed="(mode === '{{ $key }}').toString()" @click="set('{{ $key }}')">{{ $label }}</button>@endforeach
        </div>
    @else
        <button type="button" class="hx-mode-drop" @click="open = !open" :aria-expanded="open.toString()" aria-haspopup="true">
            <span x-text="{{ \Illuminate\Support\Js::from($modes) }}[mode]">{{ __('Pickup') }}</span><x-ui.icon name="chevron-down" class="size-4" />
        </button>
        <div class="hx-mode-menu" x-show="open" x-cloak x-transition role="group" aria-label="{{ __('How would you like your order?') }}">
            @foreach ($modes as $key => $label)<button type="button" :aria-pressed="(mode === '{{ $key }}').toString()" @click="set('{{ $key }}'); open = false">{{ $label }}</button>@endforeach
        </div>
    @endif
    <p class="hx-mode-note" x-show="mode === 'delivery'" x-cloak>
        @if ($uber || $door)
            {{ __('Delivered by:') }} @if ($uber)<a href="{{ $uber }}" target="_blank" rel="noopener">Uber Eats</a>@endif @if ($door)<a href="{{ $door }}" target="_blank" rel="noopener">DoorDash</a>@endif
        @else
            {{ __('Delivery is coming soon; pickup is ready in :n min.', ['n' => $website->setting('pickup_minutes', $site) ?? 20]) }}
        @endif
    </p>
    <p class="hx-mode-note" x-show="mode === 'dinein'" x-cloak>{{ __('Scan the QR code on your table to order to it.') }}</p>
</div>
