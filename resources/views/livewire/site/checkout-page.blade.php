@php
    $format = \App\Support\Money\MoneyFormat::for(tenant());
    $website = app(\App\Support\Website\Website::class);
    $site = $website->site();
    $hours = \App\Support\Website\Hours::state($this->branch());
    $prep = (int) ($website->setting('pickup_minutes', $site) ?? 20);
    $slots = $this->slots();
    $details = app(\App\Support\Website\SiteCart::class)->details($cart);
    $discounts = $this->discounts();
    $menuUrl = route('tenant.site.menu', array_filter(['table' => $table]));
    $signedIn = $this->customer() !== null;
    $count = (int) array_sum(array_column($cart, 'quantity'));
@endphp
<div class="co" data-mp-count="{{ $count }}">
    <a href="{{ $menuUrl }}" class="co-back"><x-ui.icon name="chevron-left" class="size-4 rtl:rotate-180" />{{ __('Back to menu') }}</a>
    <h1 class="co-title">{{ __('Checkout') }}</h1>

    @if ($payingOrder && $clientSecret && ($paying = \App\Models\Order::query()->where('reference', $payingOrder)->first()))
        {{-- Card step: the Stripe Payment Element talks to Stripe directly; card data never reaches our server. --}}
        <div class="co-grid">
            <section class="co-card" aria-labelledby="co-card-pay">
                <h2 id="co-card-pay" class="co-h"><span class="co-step">3</span>{{ __('Pay by card, Apple Pay or Google Pay') }}</h2>
                <div wire:ignore x-data="wsStripePay(@js(app(\App\Support\Payments\RestaurantPayments::class)->publishableKey()), @js($clientSecret), @js(route('tenant.site.order', $paying->reference)))" class="grid gap-3">
                    <div x-ref="element" class="co-stripe"><p class="co-hint">{{ __('Loading secure payment…') }}</p></div>
                    <p class="co-error" role="alert" x-show="error" x-text="error"></p>
                    <button type="button" class="co-place" x-on:click="pay()" x-bind:disabled="busy || !ready">
                        <span x-show="!busy">{{ __('Pay') }} · <x-money :minor="max(0, $paying->total_minor - app(\App\Actions\Orders\TakePayment::class)->paid($paying))" :format="$format" /></span>
                        <span x-show="busy" x-cloak class="inline-flex items-center gap-2"><span class="co-spin" aria-hidden="true"></span>{{ __('Paying…') }}</span>
                    </button>
                    <p class="co-fine">{{ __('Payments go straight to :name through Stripe.', ['name' => tenant()->name]) }}</p>
                </div>
            </section>
            <aside class="co-sum"><h2 class="co-h">{{ __('Order #:n', ['n' => $paying->daily_number]) }}</h2>
                <dl class="co-totals"><div class="is-total"><dt>{{ __('Total') }}</dt><dd><x-money :minor="$paying->total_minor" :format="$format" /></dd></div></dl>
                <p class="co-fine">{{ __('The kitchen starts as soon as the payment goes through.') }}</p>
            </aside>
        </div>
    @elseif ($cart === [])
        <div class="mp-empty"><x-ui.icon name="shopping-bag" class="size-8" />
            <p>{{ __('Your order is empty. Add a dish to get started.') }}</p>
            <a href="{{ $menuUrl }}" class="co-place">{{ __('See the menu') }}</a>
        </div>
    @else
        <form wire:submit="place" class="co-grid" novalidate>
            <div class="co-main">
                {{-- 1. How and when --}}
                <section class="co-card" aria-labelledby="co-how">
                    <h2 id="co-how" class="co-h"><span class="co-step">1</span>{{ __('How and when') }}</h2>
                    @if ($diningTable)
                        <p class="co-mode is-on"><x-ui.icon name="utensils" class="size-5" />{{ __('Dine in · table :name', ['name' => $diningTable->name]) }}</p>
                        <p class="co-hint">{{ __('We bring it to your table. Pay at the counter or ask a member of staff.') }}</p>
                    @else
                        @php $canDeliver = $this->deliveryAvailable() @endphp
                        <div class="co-modes" role="radiogroup" aria-label="{{ __('How') }}">
                            <label @class(['co-mode', 'is-on' => $mode === 'pickup'])><input type="radio" class="sr-only" wire:model.live="mode" value="pickup"><x-ui.icon name="shopping-bag" class="size-5" />{{ __('Pickup') }}</label>
                            @if ($canDeliver)
                                <label @class(['co-mode', 'is-on' => $mode === 'delivery'])><input type="radio" class="sr-only" wire:model.live="mode" value="delivery"><x-ui.icon name="bike" class="size-5" />{{ __('Delivery') }}<small>Uber</small></label>
                            @else
                                <span class="co-mode" aria-disabled="true"><x-ui.icon name="bike" class="size-5" />{{ __('Delivery') }}<small>{{ __('Not available') }}</small></span>
                            @endif
                        </div>
                        @if ($mode === 'delivery')
                            {{-- Delivery address → Uber Direct quote (fee and ETA). --}}
                            <div class="co-fields">
                                <label class="co-field co-wide"><span class="co-label">{{ __('Street address') }} <abbr title="{{ __('required') }}">*</abbr></span>
                                    <input type="text" wire:model.blur="address.street" class="input" maxlength="120" autocomplete="address-line1" required></label>
                                <label class="co-field co-wide"><span class="co-label">{{ __('Unit, floor (optional)') }}</span>
                                    <input type="text" wire:model.blur="address.street2" class="input" maxlength="120" autocomplete="address-line2"></label>
                                <label class="co-field"><span class="co-label">{{ __('Suburb or city') }} <abbr title="{{ __('required') }}">*</abbr></span>
                                    <input type="text" wire:model.blur="address.city" class="input" maxlength="80" autocomplete="address-level2" required></label>
                                <label class="co-field"><span class="co-label">{{ __('State') }}</span>
                                    <input type="text" wire:model.blur="address.state" class="input" maxlength="40" autocomplete="address-level1"></label>
                                <label class="co-field"><span class="co-label">{{ __('Postcode') }} <abbr title="{{ __('required') }}">*</abbr></span>
                                    <input type="text" inputmode="numeric" wire:model.blur="address.postcode" class="input" maxlength="12" autocomplete="postal-code" required></label>
                                <label class="co-field co-wide"><span class="co-label">{{ __('Notes for the courier') }}</span>
                                    <input type="text" wire:model.blur="address.instructions" class="input" maxlength="200" placeholder="{{ __('e.g. buzzer 12, leave at the door') }}"></label>
                            </div>
                            @foreach (['address.street', 'address.city', 'address.postcode', 'address'] as $field)@error($field)<p role="alert" class="co-error">{{ $message }}</p>@enderror @endforeach
                            @if ($quote)
                                <p class="co-mode is-on"><x-ui.icon name="bike" class="size-5" />
                                    {{ $quote['fee'] > 0 ? __('Delivery :fee', ['fee' => $format->format((int) $quote['fee'])]) : __('Free delivery') }}@if ($quote['minutes']) · {{ __('about :n min', ['n' => $quote['minutes']]) }}@endif
                                    <small>{{ __('by Uber') }}</small></p>
                            @else
                                <button type="button" class="btn btn-quiet min-h-11" wire:click="getQuote" wire:loading.attr="disabled" wire:target="getQuote">
                                    <span wire:loading.remove wire:target="getQuote">{{ __('Check delivery price') }}</span><span wire:loading wire:target="getQuote">{{ __('Asking Uber…') }}</span></button>
                            @endif
                        @else
                        @if ($hours['label'] !== '')<p class="co-hint">{{ $hours['label'] }}</p>@endif
                        @php
                            $open = $this->openNow();
                            $laterToday = $slots->isNotEmpty() && str_starts_with((string) $slots->keys()->first(), now(\App\Support\Branches\BusinessDay::timezone($this->branch()))->toDateString());
                        @endphp
                        @unless ($open)<p class="co-hint co-closed" role="status"><x-ui.icon name="clock" class="size-4" />{{ __('Closed now — order for later') }}</p>@endunless
                        <fieldset class="co-when">
                            <legend class="co-label">{{ __('Pickup time') }}</legend>
                            @if ($open)<label @class(['co-pill', 'is-on' => $when === 'asap'])><input type="radio" class="sr-only" wire:model.live="when" value="asap">{{ __('As soon as possible (~:n min)', ['n' => $prep]) }}</label>@endif
                            @if ($slots->isNotEmpty())
                                <label @class(['co-pill co-slot', 'is-on' => $when !== 'asap'])><span>{{ $laterToday ? __('Later today') : __('Next opening') }}</span>
                                    <select wire:model.live="when" class="input" aria-label="{{ __('Pickup time') }}">
                                        @if ($open)<option value="asap">{{ __('Choose a time') }}</option>@endif
                                        @foreach ($slots as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                    </select></label>
                            @endif
                        </fieldset>
                        @endif
                        @error('when')<p role="alert" class="co-error">{{ $message }}</p>@enderror
                    @endif
                </section>

                {{-- 2. Your details --}}
                <section class="co-card" aria-labelledby="co-you">
                    <h2 id="co-you" class="co-h"><span class="co-step">2</span>{{ __('Your details') }}</h2>
                    @unless ($signedIn)
                        <p class="co-nudge"><x-ui.icon name="gift" class="size-4" />{{ __('Have an account?') }}
                            <a href="{{ route('tenant.login') }}">{{ __('Sign in to collect points') }}</a></p>
                    @endunless
                    <div class="co-fields">
                        {{-- Each field keeps its own error inside its grid cell, so a message never lands in the
                             next field's column or pushes it down (BUG-06). --}}
                        <div class="co-field">
                            <label><span class="co-label">{{ __('Name') }}@unless ($diningTable) <abbr title="{{ __('required') }}">*</abbr>@endunless</span>
                                <input type="text" wire:model.blur="name" class="input" maxlength="80" autocomplete="name" @unless ($diningTable) required @endunless aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}"></label>
                            @error('name')<p role="alert" class="co-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="co-field">
                            <label><span class="co-label">{{ __('Phone') }}@unless ($diningTable) <abbr title="{{ __('required') }}">*</abbr>@endunless</span>
                                <input type="tel" inputmode="tel" wire:model.blur="phone" class="input" maxlength="32" autocomplete="tel" @unless ($diningTable) required @endunless aria-invalid="{{ $errors->has('phone') ? 'true' : 'false' }}"></label>
                            @error('phone')<p role="alert" class="co-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="co-field co-wide">
                            <label><span class="co-label">{{ __('Email') }} <small>({{ __('for the receipt, optional') }})</small></span>
                                <input type="email" inputmode="email" wire:model.blur="email" class="input" maxlength="120" autocomplete="email" aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"></label>
                            @error('email')<p role="alert" class="co-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="co-field co-wide">
                            <label><span class="co-label">{{ __('Notes for the kitchen') }}</span>
                                <textarea wire:model.blur="notes" class="input" rows="2" maxlength="200"></textarea></label>
                        </div>
                    </div>
                </section>

                {{-- 3. Payment --}}
                <section class="co-card" aria-labelledby="co-pay">
                    <h2 id="co-pay" class="co-h"><span class="co-step">3</span>{{ __('Payment') }}</h2>
                    @php $methods = $this->methods() @endphp
                    @if ($methods === [])
                        <p class="co-error">{{ __('Online ordering is not available right now. Please call the restaurant.') }}</p>
                    @else
                        <div class="co-modes" role="radiogroup" aria-label="{{ __('How to pay') }}">
                            @foreach ($methods as $m)
                                <label @class(['co-mode', 'is-on' => $pay === $m])><input type="radio" class="sr-only" wire:model.live="pay" value="{{ $m }}">
                                    <x-ui.icon :name="['stripe' => 'credit-card', 'paypal' => 'wallet', 'counter' => 'store'][$m]" class="size-5" />
                                    {{ ['stripe' => __('Card / Apple Pay / Google Pay'), 'paypal' => 'PayPal', 'counter' => $diningTable ? __('Pay at your table') : __('Pay at pickup')][$m] }}</label>
                            @endforeach
                        </div>
                    @endif
                    @error('pay')<p role="alert" class="co-error">{{ $message }}</p>@enderror
                    @if ($website->tipsOn())
                        <fieldset class="co-when">
                            <legend class="co-label">{{ __('Add a tip for the team') }}</legend>
                            @foreach ([0, 10, 15, 20] as $pct)
                                <label @class(['co-pill', 'is-on' => $tipPercent === $pct])><input type="radio" class="sr-only" wire:model.live="tipPercent" value="{{ $pct }}">{{ $pct === 0 ? __('No tip') : $pct.'%' }}</label>
                            @endforeach
                        </fieldset>
                    @endif
                </section>
            </div>

            {{-- 4. Order summary: sticky on the right, below on phones. --}}
            <aside class="co-sum" aria-labelledby="co-sum">
                <h2 id="co-sum" class="co-h">{{ __('Your order') }} <span class="co-count">{{ trans_choice(':n item|:n items', $count, ['n' => $count]) }}</span></h2>
                <ul class="co-lines">
                    @foreach ($cart as $i => $line)
                        <li class="co-line" wire:key="co-line-{{ $i }}">
                            <div class="min-w-0">
                                <p class="co-line-name">{{ $line['name'] }}</p>
                                @if (($details[$i] ?? '') !== '')<p class="co-line-sub">{{ $details[$i] }}</p>@endif
                                @if (($line['note'] ?? '') !== '')<p class="co-line-sub">“{{ $line['note'] }}”</p>@endif
                                <div class="mc-stepper is-small" role="group" aria-label="{{ __('Quantity of :item', ['item' => $line['name']]) }}">
                                    <button type="button" wire:click="changeQuantity({{ $i }}, -1)" aria-label="{{ __('Fewer :item', ['item' => $line['name']]) }}"><x-ui.icon :name="$line['quantity'] > 1 ? 'minus' : 'trash-2'" class="size-4" /></button>
                                    <span>{{ $line['quantity'] }}</span>
                                    <button type="button" wire:click="changeQuantity({{ $i }}, 1)" @disabled($line['quantity'] >= 20) aria-label="{{ __('More :item', ['item' => $line['name']]) }}"><x-ui.icon name="plus" class="size-4" /></button>
                                </div>
                            </div>
                            <x-money :minor="$line['unit'] * $line['quantity']" :format="$format" class="co-line-price" />
                        </li>
                    @endforeach
                </ul>

                @if ($this->growthOn())
                    <details class="co-promo" @if ($code !== '') open @endif>
                        <summary>{{ __('Add promo or gift code') }}</summary>
                        <div class="co-promo-row"><input type="text" wire:model="code" class="input" maxlength="40" autocomplete="off" aria-label="{{ __('Promo or gift code') }}">
                            <button type="button" class="btn btn-quiet min-h-11" wire:click="$refresh">{{ __('Apply') }}</button></div>
                        @error('code')<p role="alert" class="co-error">{{ $message }}</p>@enderror
                    </details>
                @endif

                @php $taxLine = $this->taxEstimate(); @endphp
                <dl class="co-totals">
                    <div><dt>{{ __('Subtotal') }}</dt><dd><x-money :minor="$this->subtotal()" :format="$format" /></dd></div>
                    @foreach ($discounts as $d)
                        <div class="is-discount"><dt>{{ $d['label'] ?? $d['code'] ?? __('Discount') }}</dt><dd>−<x-money :minor="(int) $d['amount_minor']" :format="$format" /></dd></div>
                    @endforeach
                    {{-- BUG-10: show sales tax that is added on top of prices (e.g. US / GA). Tax-inclusive prices
                         carry it in the total instead, noted below. --}}
                    @if (! $taxLine['inclusive'] && $taxLine['tax'] > 0)<div><dt>{{ __('Sales tax') }}</dt><dd><x-money :minor="$taxLine['tax']" :format="$format" /></dd></div>@endif
                    @if ($this->deliveryFee() > 0 || ($mode === 'delivery' && $quote))<div><dt>{{ __('Delivery') }}</dt><dd>@if ($this->deliveryFee() > 0)<x-money :minor="$this->deliveryFee()" :format="$format" />@else{{ __('Free') }}@endif</dd></div>@endif
                    @if ($this->tip() > 0)<div><dt>{{ __('Tip') }}</dt><dd><x-money :minor="$this->tip()" :format="$format" /></dd></div>@endif
                    <div class="is-total"><dt>{{ __('Total') }}@if ($taxLine['inclusive'] && $taxLine['tax'] > 0) <small>({{ __('incl. :tax tax', ['tax' => $format->format($taxLine['tax'])]) }})</small>@elseif ($note = \App\Support\Website\Website::priceNote()) <small>({{ $note }})</small>@endif</dt><dd><x-money :minor="$this->total()" :format="$format" /></dd></div>
                </dl>
                @error('cart')<p role="alert" class="co-error">{{ $message }}</p>@enderror
                @error('lines')<p role="alert" class="co-error">{{ $message }}</p>@enderror

                @if ($pay === 'paypal')
                    {{-- PayPal Smart Buttons: the order is created and captured on our server. --}}
                    <div wire:ignore wire:key="pp-{{ $pay }}" x-data="wsPayPal(@js(app(\App\Support\Payments\RestaurantPayments::class)->paypalClientId()), @js(strtoupper((string) tenant()->currency_code)))"><div x-ref="buttons"></div></div>
                    @error('pay')<p role="alert" class="co-error">{{ $message }}</p>@enderror
                @else
                <button type="submit" class="co-place" wire:loading.attr="disabled" wire:target="place" @disabled($this->methods() === [])>
                    <span wire:loading.remove wire:target="place">{{ $pay === 'stripe' ? __('Continue to payment') : __('Place order') }} · <x-money :minor="$this->total()" :format="$format" /></span>
                    <span wire:loading wire:target="place" class="inline-flex items-center gap-2"><span class="co-spin" aria-hidden="true"></span>{{ __('Placing your order…') }}</span>
                </button>
                @endif
                <p class="co-fine">{{ $pay === 'counter' ? __('By placing your order you agree to pay the total shown when you collect it.') : __('Your order goes to the kitchen once the payment is confirmed.') }}</p>
            </aside>
        </form>
    @endif
</div>
@script
<script>
    // BUG-07: when placing the order fails validation, bring the first invalid field into view and focus it.
    $wire.on('checkout-invalid', () => {
        requestAnimationFrame(() => {
            const root = $wire.$el;
            const bad = root.querySelector('[aria-invalid="true"]') || root.querySelector('.co-error');
            if (!bad) return;
            const cell = bad.closest('.co-field, .co-card, fieldset') || bad;
            const input = cell.querySelector('input, select, textarea');
            (input || bad).scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (input) { try { input.focus({ preventScroll: true }); } catch (e) {} }
        });
    });
</script>
@endscript
