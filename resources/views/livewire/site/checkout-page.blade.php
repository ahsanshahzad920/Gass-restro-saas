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

    @if ($cart === [])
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
                        <div class="co-modes" role="radiogroup" aria-label="{{ __('How') }}">
                            <span class="co-mode is-on" role="radio" aria-checked="true"><x-ui.icon name="shopping-bag" class="size-5" />{{ __('Pickup') }}</span>
                            <span class="co-mode" role="radio" aria-checked="false" aria-disabled="true"><x-ui.icon name="bike" class="size-5" />{{ __('Delivery') }}<small>{{ __('Soon') }}</small></span>
                        </div>
                        @if ($hours['label'] !== '')<p class="co-hint">{{ $hours['label'] }}</p>@endif
                        <fieldset class="co-when">
                            <legend class="co-label">{{ __('Pickup time') }}</legend>
                            <label @class(['co-pill', 'is-on' => $when === 'asap'])><input type="radio" class="sr-only" wire:model.live="when" value="asap">{{ __('As soon as possible (~:n min)', ['n' => $prep]) }}</label>
                            @if ($slots->isNotEmpty())
                                <label @class(['co-pill co-slot', 'is-on' => $when !== 'asap'])><span>{{ __('Later today') }}</span>
                                    <select wire:model.live="when" class="input" aria-label="{{ __('Pickup time') }}">
                                        <option value="asap">{{ __('Choose a time') }}</option>
                                        @foreach ($slots as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                    </select></label>
                            @endif
                        </fieldset>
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
                        <label class="co-field"><span class="co-label">{{ __('Name') }}@unless ($diningTable) <abbr title="{{ __('required') }}">*</abbr>@endunless</span>
                            <input type="text" wire:model.blur="name" class="input" maxlength="80" autocomplete="name" @unless ($diningTable) required @endunless aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}"></label>
                        @error('name')<p role="alert" class="co-error">{{ $message }}</p>@enderror
                        <label class="co-field"><span class="co-label">{{ __('Phone') }}@unless ($diningTable) <abbr title="{{ __('required') }}">*</abbr>@endunless</span>
                            <input type="tel" inputmode="tel" wire:model.blur="phone" class="input" maxlength="32" autocomplete="tel" @unless ($diningTable) required @endunless aria-invalid="{{ $errors->has('phone') ? 'true' : 'false' }}"></label>
                        @error('phone')<p role="alert" class="co-error">{{ $message }}</p>@enderror
                        <label class="co-field co-wide"><span class="co-label">{{ __('Email') }} <small>({{ __('for the receipt, optional') }})</small></span>
                            <input type="email" inputmode="email" wire:model.blur="email" class="input" maxlength="120" autocomplete="email" aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"></label>
                        @error('email')<p role="alert" class="co-error co-wide">{{ $message }}</p>@enderror
                        <label class="co-field co-wide"><span class="co-label">{{ __('Notes for the kitchen') }}</span>
                            <textarea wire:model.blur="notes" class="input" rows="2" maxlength="200"></textarea></label>
                    </div>
                </section>

                {{-- 3. Payment --}}
                <section class="co-card" aria-labelledby="co-pay">
                    <h2 id="co-pay" class="co-h"><span class="co-step">3</span>{{ __('Payment') }}</h2>
                    <p class="co-mode is-on"><x-ui.icon name="wallet" class="size-5" />{{ $diningTable ? __('Pay at your table or the counter') : __('Pay when you pick up') }}<small>{{ __('Cash or card') }}</small></p>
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

                <dl class="co-totals">
                    <div><dt>{{ __('Subtotal') }}</dt><dd><x-money :minor="$this->subtotal()" :format="$format" /></dd></div>
                    @foreach ($discounts as $d)
                        <div class="is-discount"><dt>{{ $d['label'] ?? $d['code'] ?? __('Discount') }}</dt><dd>−<x-money :minor="(int) $d['amount_minor']" :format="$format" /></dd></div>
                    @endforeach
                    @if ($this->tip() > 0)<div><dt>{{ __('Tip') }}</dt><dd><x-money :minor="$this->tip()" :format="$format" /></dd></div>@endif
                    <div class="is-total"><dt>{{ __('Total') }}@if ($note = \App\Support\Website\Website::priceNote()) <small>({{ $note }})</small>@endif</dt><dd><x-money :minor="$this->total()" :format="$format" /></dd></div>
                </dl>
                @error('cart')<p role="alert" class="co-error">{{ $message }}</p>@enderror
                @error('lines')<p role="alert" class="co-error">{{ $message }}</p>@enderror

                <button type="submit" class="co-place" wire:loading.attr="disabled" wire:target="place">
                    <span wire:loading.remove wire:target="place">{{ __('Place order') }} · <x-money :minor="$this->total()" :format="$format" /></span>
                    <span wire:loading wire:target="place" class="inline-flex items-center gap-2"><span class="co-spin" aria-hidden="true"></span>{{ __('Placing your order…') }}</span>
                </button>
                <p class="co-fine">{{ __('By placing your order you agree to pay the total shown when you collect it.') }}</p>
            </aside>
        </form>
    @endif
</div>
