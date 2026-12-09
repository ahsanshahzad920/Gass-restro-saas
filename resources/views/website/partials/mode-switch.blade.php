{{-- Header Pickup / Delivery / Dine-in switch; the same choice as the menu page and checkout
     ($store.order). An order type the restaurant cannot take yet is shown but not offered: a dead
     button that looks live is worse than one that says it is not ready. --}}
{{-- Resolved here rather than taken from the view: this partial is also rendered inside the
     Livewire order page, which does not share the website's view data. --}}
@php($modeWebsite = app(\App\Support\Website\Website::class))
@php($branch = app(\App\Support\Website\Catalog::class)->branch())
@php($off = [
    'delivery' => ! $modeWebsite->setting('ubereats_url') && ! $modeWebsite->setting('doordash_url'),
    'dinein' => $branch !== null && ! $branch->accepts_dine_in,
])
<div class="ws-mode-toggle {{ $class ?? '' }}" role="group" aria-label="{{ __('How would you like your order?') }}" x-data>
    @foreach (['pickup' => __('Pickup'), 'delivery' => __('Delivery'), 'dinein' => __('Dine-in')] as $key => $label)
        @if ($off[$key] ?? false)
            <button type="button" class="ws-mode-btn" disabled aria-disabled="true" title="{{ __(':mode is not available yet.', ['mode' => $label]) }}">{{ $label }}<span class="ws-mode-soon">{{ __('Soon') }}</span></button>
        @else
            <button type="button" class="ws-mode-btn" :class="$store.order.mode === '{{ $key }}' && 'is-active'" :aria-pressed="($store.order.mode === '{{ $key }}').toString()" @click="$store.order.set('{{ $key }}')">{{ $label }}</button>
        @endif
    @endforeach
</div>
