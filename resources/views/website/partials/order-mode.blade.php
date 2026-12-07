{{-- Pickup / Delivery / Dine-in. Without JavaScript all three explanations simply show. --}}
@php($uber = $website->setting('ubereats_url', $site))
@php($door = $website->setting('doordash_url', $site))
<div class="ws-mode" x-data>
    <div class="ws-mode-toggle" role="group" aria-label="{{ __('How would you like your order?') }}">
        @foreach (['pickup' => __('Pickup'), 'delivery' => __('Delivery'), 'dinein' => __('Dine-in')] as $key => $label)
            <button type="button" class="ws-mode-btn" :class="$store.order.mode === '{{ $key }}' && 'is-active'" :aria-pressed="($store.order.mode === '{{ $key }}').toString()" @click="$store.order.set('{{ $key }}')">{{ $label }}</button>
        @endforeach
    </div>
    <p class="ws-mode-note" x-show="$store.order.mode === 'pickup'">{{ __('Order here and collect it in about :n minutes.', ['n' => $website->setting('pickup_minutes', $site) ?? 20]) }}</p>
    <p class="ws-mode-note" x-show="$store.order.mode === 'delivery'">
        @if ($uber || $door)
            {{ __('Delivered by our partners:') }}
            @if ($uber)<a href="{{ $uber }}" target="_blank" rel="noopener" class="underline">Uber Eats</a>@endif
            @if ($door)<a href="{{ $door }}" target="_blank" rel="noopener" class="underline">DoorDash</a>@endif
        @else
            {{ __('Delivery is coming soon. Pickup is ready when you are.') }}
        @endif
    </p>
    <p class="ws-mode-note" x-show="$store.order.mode === 'dinein'">{{ __('At the restaurant? Scan the QR code on your table to order to it.') }}</p>
</div>
