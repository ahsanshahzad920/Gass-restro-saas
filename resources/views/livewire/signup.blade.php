<div class="mx-auto w-full max-w-2xl" x-data x-init="$wire.timezone = Intl.DateTimeFormat().resolvedOptions().timeZone">
    {{-- Steps --}}
    <ol class="mb-8 grid grid-cols-3 gap-2 text-sm font-semibold" aria-label="{{ __('Sign-up steps') }}">
        @foreach ([1 => __('You'), 2 => __('Your restaurant'), 3 => __('Plan')] as $n => $label)
            <li @class(['flex items-center gap-2 rounded-full border px-3 py-2', 'border-ink bg-ink text-white' => $step === $n, 'border-line bg-white text-ink-soft' => $step !== $n]) @if ($step === $n) aria-current="step" @endif>
                <span @class(['grid size-6 shrink-0 place-items-center rounded-full text-xs', 'bg-white text-ink' => $step === $n, 'bg-tomato-50 text-tomato-700' => $step !== $n])>{{ $step > $n ? '✓' : $n }}</span>
                <span class="truncate">{{ $label }}</span>
            </li>
        @endforeach
    </ol>

    <form wire:submit="{{ $step === 3 ? 'submit' : 'next' }}" class="lp-card grid gap-5 p-6 sm:p-8" novalidate>
        @if ($step === 1)
            <h1 class="text-3xl font-extrabold">{{ __('Create your account') }}</h1>
            <label class="grid gap-1.5 font-semibold">{{ __('Your name') }}
                <input type="text" wire:model="name" autocomplete="name" class="lp-input" required maxlength="120" aria-describedby="err-name">
                @error('name')<span id="err-name" class="text-sm font-medium text-tomato-700">{{ $message }}</span>@enderror
            </label>
            <label class="grid gap-1.5 font-semibold">{{ __('Email') }}
                <input type="email" wire:model="email" autocomplete="email" class="lp-input" required aria-describedby="err-email">
                @error('email')<span id="err-email" class="text-sm font-medium text-tomato-700">{{ $message }}</span>@enderror
            </label>
            <label class="grid gap-1.5 font-semibold">{{ __('Password') }}
                <input type="password" wire:model="password" autocomplete="new-password" class="lp-input" required aria-describedby="err-password hint-password">
                <span id="hint-password" class="text-sm font-normal text-ink-soft">{{ __('At least 12 characters with letters and numbers.') }}</span>
                @error('password')<span id="err-password" class="text-sm font-medium text-tomato-700">{{ $message }}</span>@enderror
            </label>
            <p class="text-sm text-ink-soft">{{ __('Already have an account?') }} <a href="{{ route('login') }}" class="font-semibold text-tomato-700 underline">{{ __('Sign in') }}</a></p>
        @elseif ($step === 2)
            <h1 class="text-3xl font-extrabold">{{ __('Your restaurant') }}</h1>
            <label class="grid gap-1.5 font-semibold">{{ __('Restaurant name') }}
                <input type="text" wire:model.live.debounce.400ms="restaurant" class="lp-input" required maxlength="120" aria-describedby="err-restaurant">
                @error('restaurant')<span id="err-restaurant" class="text-sm font-medium text-tomato-700">{{ $message }}</span>@enderror
            </label>
            <div class="grid gap-1.5">
                <label for="slug" class="font-semibold">{{ __('Web address') }}</label>
                <div class="flex items-stretch overflow-hidden rounded-[0.875rem] border-[1.5px] border-line bg-white focus-within:border-ink">
                    <input id="slug" type="text" wire:model.live.debounce.500ms="slug" class="min-w-0 grow px-3.5 py-3 outline-none" required maxlength="63" autocapitalize="off" spellcheck="false" aria-describedby="slug-state">
                    <span class="flex items-center bg-paper px-3 text-sm text-ink-soft">.{{ $domain }}</span>
                </div>
                <p id="slug-state" class="text-sm" aria-live="polite">
                    <span wire:loading wire:target="slug,restaurant" class="text-ink-soft">{{ __('Checking…') }}</span>
                    <span wire:loading.remove wire:target="slug,restaurant">
                        @error('slug')<span class="font-medium text-tomato-700">{{ $message }}</span>
                        @else @if ($slug !== '')<span class="font-medium text-basil">✓ {{ __(':host is available', ['host' => $slug.'.'.$domain]) }}</span>@endif @enderror
                    </span>
                </p>
            </div>
            <label class="grid gap-1.5 font-semibold">{{ __('Country') }}
                <select wire:model.live="country" class="lp-input">
                    @foreach (['AU' => 'Australia', 'US' => 'United States', 'NZ' => 'New Zealand', 'GB' => 'United Kingdom', 'CA' => 'Canada', 'AE' => 'United Arab Emirates', 'PK' => 'Pakistan', 'IN' => 'India', 'OTHER' => __('Other')] as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @else
            <h1 class="text-3xl font-extrabold">{{ __('Choose your plan') }}</h1>
            <div class="flex flex-wrap gap-2">
                <div class="lp-toggle" role="group" aria-label="{{ __('Billing period') }}">
                    <button type="button" wire:click="$set('interval', 'monthly')" aria-pressed="{{ $interval === 'monthly' ? 'true' : 'false' }}">{{ __('Monthly') }}</button>
                    <button type="button" wire:click="$set('interval', 'yearly')" aria-pressed="{{ $interval === 'yearly' ? 'true' : 'false' }}">{{ __('Yearly') }}</button>
                </div>
                <div class="lp-toggle" role="group" aria-label="{{ __('Currency') }}">
                    @foreach (['USD', 'AUD'] as $cur)<button type="button" wire:click="$set('currency', '{{ $cur }}')" aria-pressed="{{ $currency === $cur ? 'true' : 'false' }}">{{ $cur }}</button>@endforeach
                </div>
            </div>
            <fieldset class="grid gap-3">
                <legend class="sr-only">{{ __('Plan') }}</legend>
                @foreach ($plans as $p)
                    @php($pp = $p->prices->first(fn ($x) => $x->interval->value === $interval && $x->currency_code === $currency))
                    @continue($pp === null)
                    <label @class(['flex cursor-pointer items-center justify-between gap-4 rounded-2xl border-2 p-4', 'border-ink bg-paper' => $plan === $p->key, 'border-line' => $plan !== $p->key])>
                        <span class="flex items-center gap-3">
                            <input type="radio" wire:model.live="plan" value="{{ $p->key }}" class="size-5 accent-[#b8321a]">
                            <span><span class="block font-bold">{{ $p->name }} @if ($p->is_popular)<span class="ms-1 rounded-full bg-tomato-50 px-2 py-0.5 text-xs text-tomato-700">{{ __('Most popular') }}</span>@endif</span>
                                @if ($p->tagline)<span class="text-sm text-ink-soft">{{ $p->tagline }}</span>@endif</span>
                        </span>
                        <span class="shrink-0 text-end font-display text-xl font-extrabold">{{ $pp->amount()->format() }}<span class="block text-xs font-semibold text-ink-soft">/ {{ $interval === 'yearly' ? __('year') : __('month') }}</span></span>
                    </label>
                @endforeach
                @error('plan')<span class="text-sm font-medium text-tomato-700">{{ $message }}</span>@enderror
            </fieldset>

            <fieldset class="grid gap-3">
                <legend class="mb-1 font-semibold">{{ __('How do you want to start?') }}</legend>
                @if ($this->trialWithoutCard())
                <label @class(['flex cursor-pointer gap-3 rounded-2xl border-2 p-4', 'border-ink bg-paper' => $pay === 'trial', 'border-line' => $pay !== 'trial'])>
                    <input type="radio" wire:model.live="pay" value="trial" class="mt-1 size-5 accent-[#b8321a]">
                    <span><span class="block font-bold">{{ __('Free trial, no card') }}</span><span class="text-sm text-ink-soft">{{ __('Choose how to pay later from Plan & billing.') }}</span></span>
                </label>
                @endif
                @foreach ($gatewayList as $g)
                    <label @class(['flex cursor-pointer gap-3 rounded-2xl border-2 p-4', 'border-ink bg-paper' => $pay === $g->value, 'border-line' => $pay !== $g->value])>
                        <input type="radio" wire:model.live="pay" value="{{ $g->value }}" class="mt-1 size-5 accent-[#b8321a]">
                        <span><span class="block font-bold">{{ $g === \App\Enums\PaymentGateway::Stripe ? __('Card (Stripe)') : 'PayPal' }}</span><span class="text-sm text-ink-soft">{{ __('Add it now. The first payment is taken when the free trial ends.') }}</span></span>
                    </label>
                @endforeach
                @error('pay')<span class="text-sm font-medium text-tomato-700">{{ $message }}</span>@enderror
            </fieldset>

            @if ($pay !== 'trial')
                <label class="grid gap-1.5 font-semibold">{{ __('Coupon code (optional)') }}
                    <input type="text" wire:model="coupon" class="lp-input uppercase" maxlength="32" autocapitalize="characters">
                    @error('coupon')<span class="text-sm font-medium text-tomato-700">{{ $message }}</span>@enderror
                </label>
            @endif

            <label class="flex items-start gap-3 text-sm">
                <input type="checkbox" wire:model="terms" class="mt-0.5 size-5 accent-[#b8321a]">
                <span>{{ __('I agree to the') }} @foreach ($this->legalLinks() as $label => $href)<a href="{{ $href }}" target="_blank" class="font-semibold text-tomato-700 underline">{{ $label }}</a>{{ $loop->last ? '.' : ($loop->remaining === 1 ? ' '.__('and').' ' : ', ') }}@endforeach @if ($this->legalLinks() === []){{ __('terms of service and privacy policy.') }}@endif</span>
            </label>
            @if ($site = \App\Support\Turnstile::siteKey())
                <div wire:ignore x-data x-on:turnstile.window="$wire.captcha = $event.detail"><div class="cf-turnstile" data-sitekey="{{ $site }}" data-callback="onTurnstile"></div></div>
                <script>window.onTurnstile = (t) => window.dispatchEvent(new CustomEvent('turnstile', { detail: t }));</script>
                <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            @endif
            @error('terms')<span class="-mt-3 text-sm font-medium text-tomato-700">{{ $message }}</span>@enderror
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
            @if ($step > (auth()->check() ? 2 : 1))
                <button type="button" wire:click="back" class="lp-btn lp-btn-ghost">← {{ __('Back') }}</button>
            @else<span></span>@endif
            <button type="submit" class="lp-btn lp-btn-primary" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="submit,next">{{ $step === 3 ? ($pay === 'trial' ? __('Start free trial') : __('Continue to payment')) : __('Continue') }} →</span>
                <span wire:loading wire:target="submit,next">{{ __('Please wait…') }}</span>
            </button>
        </div>
    </form>
</div>
