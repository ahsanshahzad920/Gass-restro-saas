{{-- Pickup / Delivery / Dine-in. Without JavaScript all three explanations simply show. --}}
@php($uber = $website->setting('ubereats_url', $site))
@php($door = $website->setting('doordash_url', $site))
@php($branch = $catalog->branch())
{{-- An order type the restaurant does not take is shown but not offered: a dead button that looks
     live is worse than one that says it is not ready. --}}
@php($off = [
    // Without a delivery partner there is nothing behind the button: the note below already says
    // delivery is coming, so the button says the same instead of inviting a dead tap.
    'delivery' => ! $uber && ! $door,
    'dinein' => $branch !== null && ! $branch->accepts_dine_in,
])
<div class="ws-mode" x-data>
    <div class="ws-mode-toggle" role="group" aria-label="{{ __('How would you like your order?') }}">
        @foreach (['pickup' => __('Pickup'), 'delivery' => __('Delivery'), 'dinein' => __('Dine-in')] as $key => $label)
            @if ($off[$key] ?? false)
                <button type="button" class="ws-mode-btn" disabled aria-disabled="true" title="{{ __(':mode is not available yet.', ['mode' => $label]) }}">{{ $label }}<span class="ws-mode-soon">{{ __('Soon') }}</span></button>
            @else
                <button type="button" class="ws-mode-btn" :class="$store.order.mode === '{{ $key }}' && 'is-active'" :aria-pressed="($store.order.mode === '{{ $key }}').toString()" @click="$store.order.set('{{ $key }}')">{{ $label }}</button>
            @endif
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
