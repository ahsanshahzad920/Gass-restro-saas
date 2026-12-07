{{-- Header Pickup / Delivery / Dine-in switch; the same choice as the menu page and checkout ($store.order). --}}
<div class="ws-mode-toggle {{ $class ?? '' }}" role="group" aria-label="{{ __('How would you like your order?') }}" x-data>
    @foreach (['pickup' => __('Pickup'), 'delivery' => __('Delivery'), 'dinein' => __('Dine-in')] as $key => $label)
        <button type="button" class="ws-mode-btn" :class="$store.order.mode === '{{ $key }}' && 'is-active'" :aria-pressed="($store.order.mode === '{{ $key }}').toString()" @click="$store.order.set('{{ $key }}')">{{ $label }}</button>
    @endforeach
</div>
