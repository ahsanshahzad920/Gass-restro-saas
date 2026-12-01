{{-- Shared by every theme: item modal, mobile order bar, AI concierge, upsell sheet. Drawn by website.js. --}}
@php
    $cart = app(\App\Support\Website\SiteCart::class);
    $money = \App\Support\Money\MoneyFormat::for(tenant());
    $shopConfig = [
        'currency' => $money->forBrowser(),
        'note' => \App\Support\Website\Website::priceNote(),
        'cartUrl' => route('tenant.site.menu'),
        'addUrl' => route('tenant.site.cart.add'),
        'addonUrl' => url('site/cart/__LINE__/addon'),
        'concierge' => url('api/v1/concierge'),
        'qty' => (object) $cart->quantities(),
    ];
    $under = str_replace(['.00', ',00'], '', $money->format(1500));
    $chips = [__('Spicy'), __('Vegetarian'), __('Under :amount', ['amount' => $under]), __('For 2 people'), __('Surprise me')];
@endphp
<script>window.wsShop = {{ \Illuminate\Support\Js::from($shopConfig) }};</script>

<dialog id="ws-item-modal" class="ws-modal" aria-labelledby="ws-item-title">
    <form method="dialog" class="ws-modal-close"><button class="ws-icon-btn" aria-label="{{ __('Close') }}"><x-ui.icon name="x" class="size-5" /></button></form>
    <div data-item-body></div>
</dialog>

{{-- Mobile dock: the concierge and the order bar share one fixed bottom strip, so they never cover
     content (the page gets matching bottom padding). On desktop the concierge is a round button in
     the right margin and the order bar is hidden. --}}
<div class="ws-dock">
    @if ($website->flag('enable_ai', true, $site))
        <button type="button" class="ws-dock-ask" data-concierge-open aria-haspopup="dialog"><x-ui.icon name="sparkles" class="size-5" /><span>{{ __('Ask') }}</span><span class="sr-only">{{ __('What should I eat?') }}</span></button>
    @endif
    <a href="{{ route('tenant.site.menu') }}" class="ws-orderbar-link" data-orderbar @if ($cart->count() === 0) hidden @endif>
        <span class="ws-orderbar-count"><x-ui.icon name="shopping-bag" class="size-5" /><span data-cart-count>{{ $cart->count() }}</span></span>
        <span>{{ __('View order') }}</span>
        <span class="ws-orderbar-total"><span data-cart-total>{{ $money->format($cart->total()) }}</span>@if ($note = \App\Support\Website\Website::priceNote())<small> {{ $note }}</small>@endif</span>
    </a>
</div>

<div class="ws-sheet" data-upsell hidden role="dialog" aria-modal="false" aria-labelledby="ws-upsell-title">
    <p id="ws-upsell-title" class="ws-h text-xl font-bold">{{ __('Make it a meal?') }}</p>
    <p data-upsell-text class="mt-1"></p>
    <div class="mt-4 flex gap-2"><button type="button" class="ws-btn ws-btn-solid" data-upsell-yes>{{ __('Yes, add it') }}</button><button type="button" class="ws-btn ws-btn-outline" data-upsell-no>{{ __('No thanks') }}</button></div>
</div>

@if ($website->flag('enable_ai', true, $site))
    <button type="button" class="ws-concierge-fab" data-concierge-open aria-haspopup="dialog" title="{{ __('What should I eat?') }}"><x-ui.icon name="sparkles" class="size-6" /><span class="sr-only">{{ __('What should I eat?') }}</span></button>
    <dialog id="ws-concierge" class="ws-modal ws-concierge" aria-labelledby="ws-concierge-title">
        <form method="dialog" class="ws-modal-close"><button class="ws-icon-btn" aria-label="{{ __('Close') }}"><x-ui.icon name="x" class="size-5" /></button></form>
        <h2 id="ws-concierge-title" class="ws-h text-2xl font-bold">{{ __('What should I eat?') }}</h2>
        <p class="mt-1 text-sm opacity-80">{{ __('Tell us what you feel like. Allergies? Please tell the staff too.') }}</p>
        <div class="mt-4 flex flex-wrap gap-2" role="group" aria-label="{{ __('Quick ideas') }}">
            @foreach ($chips as $chip)
                <button type="button" class="ws-chip-btn" data-concierge-chip>{{ $chip }}</button>
            @endforeach
        </div>
        <div class="ws-concierge-log mt-4" data-concierge-log aria-live="polite"></div>
        <form class="mt-4 flex gap-2" data-concierge-form>
            <label class="sr-only" for="ws-concierge-input">{{ __('Your question') }}</label>
            <input id="ws-concierge-input" name="message" maxlength="300" required class="ws-input flex-1" placeholder="{{ __('e.g. something mild for two') }}">
            <button type="submit" class="ws-btn ws-btn-solid">{{ __('Ask') }}</button>
        </form>
    </dialog>
@endif
