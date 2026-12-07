<x-filament-panels::page>
    @php
        $sub = $this->subscription();
        $plans = $this->plans();
        $features = $this->features();
        $statusTone = ['active' => 'success', 'trialing' => 'info', 'past_due' => 'danger'];
    @endphp

    {{-- Current plan --}}
    <section class="panel grid gap-4 p-6" aria-labelledby="plan-title">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 id="plan-title" class="text-lg font-bold">{{ $sub?->plan?->name ?? __('No plan yet') }}</h2>
                @if ($sub)
                    <p class="text-ink-soft">
                        <x-filament::badge :color="$statusTone[$sub->status->value] ?? 'gray'" class="inline-flex">{{ __(str_replace('_', ' ', ucfirst($sub->status->value))) }}</x-filament::badge>
                        @if ($sub->amount_minor > 0) {{ $this->money($sub->amount_minor, $sub->currency_code) }} / {{ $sub->interval === \App\Enums\BillingInterval::Yearly ? __('year') : __('month') }} @endif
                        @if ($sub->gateway_subscription_id) · {{ $sub->gateway === \App\Enums\PaymentGateway::Stripe ? __('Card (Stripe)') : 'PayPal' }} @endif
                    </p>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-3">@if ($this->paymentMethodAction->isVisible()){{ $this->paymentMethodAction }}@endif @if ($this->resumeAction->isVisible()){{ $this->resumeAction }}@endif @if ($this->cancelAction->isVisible()){{ $this->cancelAction }}@endif</div>
        </div>

        @if ($sub?->onTrial())
            <x-ui.alert tone="accent">{{ __('Free trial: :days days left (ends :date). Choose a plan below to keep going without a break; you are not charged before the trial ends.', ['days' => max(0, (int) now()->diffInDays($sub->trial_ends_at, false)), 'date' => $sub->trial_ends_at->toFormattedDateString()]) }}</x-ui.alert>
        @elseif ($sub?->status === \App\Enums\SubscriptionStatus::PastDue)
            <x-ui.alert tone="danger">{{ __('Your last payment failed. Update your payment details before :date to keep your plan.', ['date' => $sub->grace_ends_at?->toFormattedDateString() ?? '-']) }}</x-ui.alert>
        @elseif ($sub && ! $sub->isLive())
            <x-ui.alert tone="danger">{{ __('Your restaurant is paused until a plan is paid for. Nothing has been deleted.') }}</x-ui.alert>
        @endif
        @if ($sub?->cancel_at_period_end)
            <x-ui.alert tone="accent">{{ __('Cancelled. Everything keeps working until :date.', ['date' => $sub->current_period_ends_at?->toFormattedDateString() ?? '-']) }}</x-ui.alert>
        @elseif ($sub?->isLive() && $sub->current_period_ends_at && ! $sub->onTrial())
            <p class="text-ink-soft">{{ __('Next payment on :date.', ['date' => $sub->current_period_ends_at->toFormattedDateString()]) }}</p>
        @endif
        @if ($sub?->pendingPrice)
            <p class="text-ink-soft">{{ __('Changes to :plan on :date.', ['plan' => $sub->pendingPrice->plan->name, 'date' => $sub->current_period_ends_at?->toFormattedDateString() ?? '-']) }}</p>
        @endif
        @if ($sub?->coupon)
            <p class="text-ink-soft">{{ __('Coupon :code: :label', ['code' => $sub->coupon->code, 'label' => $sub->coupon->label()]) }}</p>
        @endif
    </section>

    {{-- Usage --}}
    <section class="panel grid gap-4 p-6 sm:grid-cols-2 lg:grid-cols-3" aria-labelledby="usage-title">
        <h2 id="usage-title" class="text-lg font-bold sm:col-span-2 lg:col-span-3">{{ __('Usage') }}</h2>
        @foreach ($this->usage() as $row)
            @if ($row['limit'] === null)
                <div><p class="font-semibold">{{ $row['label'] }}</p><p class="text-ink-soft">{{ __(':used used · no limit', ['used' => number_format($row['used'])]) }}</p></div>
            @else
                <x-ui.meter :label="$row['label']" :value="$row['percent']" :text="number_format($row['used']).' / '.number_format($row['limit'])" />
            @endif
        @endforeach
    </section>

    {{-- Plans --}}
    <section class="panel grid gap-5 p-6" aria-labelledby="plans-title">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="plans-title" class="text-lg font-bold">{{ $sub?->isLive() ? __('Change plan') : __('Choose a plan') }}</h2>
            <div class="flex flex-wrap gap-2">
                <div class="inline-flex rounded-full border p-1" role="group" aria-label="{{ __('Billing period') }}">
                    @foreach (['monthly' => __('Monthly'), 'yearly' => __('Yearly')] as $key => $label)
                        <button type="button" wire:click="$set('interval', '{{ $key }}')" aria-pressed="{{ $interval === $key ? 'true' : 'false' }}" @class(['rounded-full px-3 py-1 text-sm font-semibold', 'bg-primary-600 text-white' => $interval === $key])>{{ $label }}</button>
                    @endforeach
                </div>
                @if (count($this->currencies()) > 1 && ! ($sub?->isLive() && $sub->gateway_subscription_id))
                    <div class="inline-flex rounded-full border p-1" role="group" aria-label="{{ __('Currency') }}">
                        @foreach ($this->currencies() as $code)
                            <button type="button" wire:click="$set('currency', '{{ $code }}')" aria-pressed="{{ $currency === $code ? 'true' : 'false' }}" @class(['rounded-full px-3 py-1 text-sm font-semibold', 'bg-primary-600 text-white' => $currency === $code])>{{ $code }}</button>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
        <div class="grid gap-4 md:grid-cols-3">
            @foreach ($plans as $plan)
                @php($price = $this->priceFor($plan))
                @continue($price === null)
                @php($isCurrent = $sub?->isLive() && $sub->plan_price_id === $price->id)
                <article @class(['flex flex-col gap-3 rounded-2xl border p-5', 'border-primary-500 ring-2 ring-primary-500/30' => $plan->is_popular])>
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-base font-bold">{{ $plan->name }}</h3>
                        @if ($plan->is_popular)<x-filament::badge color="primary">{{ __('Most popular') }}</x-filament::badge>@endif
                    </div>
                    @if ($plan->tagline)<p class="text-sm text-ink-soft">{{ $plan->tagline }}</p>@endif
                    <p class="text-2xl font-extrabold">{{ $price->amount()->format() }} <span class="text-sm font-medium text-ink-soft">/ {{ $interval === 'yearly' ? __('year') : __('month') }}</span></p>
                    <ul class="grid gap-1 text-sm">
                        @foreach ($features as $f)
                            @if ($f->valueFor($plan))<li class="flex gap-2"><x-ui.icon name="check" class="size-4 shrink-0 text-primary-600" />{{ $f->name }}</li>@endif
                        @endforeach
                    </ul>
                    <div class="mt-auto pt-2">
                        @if ($isCurrent)
                            <x-filament::badge color="success">{{ __('Your plan') }}</x-filament::badge>
                        @else
                            {{ ($this->choosePlanAction)(['price' => $price->id]) }}
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        @if ($this->gateways() === [])
            <p class="text-sm text-ink-soft">{{ __('Online payment is being set up. Contact us to pay by bank transfer.') }}</p>
        @endif
    </section>

    {{-- Billing details --}}
    <form wire:submit="saveDetails" class="panel grid gap-4 p-6 sm:grid-cols-2" aria-labelledby="details-title">
        <h2 id="details-title" class="text-lg font-bold sm:col-span-2">{{ __('Billing details') }}</h2>
        <label class="grid gap-1"><span class="text-sm font-semibold">{{ __('Name on invoices') }}</span><input type="text" wire:model="details.billing_name" class="fi-input rounded-lg border px-3 py-2" maxlength="120" placeholder="{{ $this->tenant()->name }}"></label>
        <label class="grid gap-1"><span class="text-sm font-semibold">{{ __('Invoice email') }}</span><input type="email" wire:model="details.billing_email" class="fi-input rounded-lg border px-3 py-2" maxlength="190"></label>
        <label class="grid gap-1 sm:col-span-2"><span class="text-sm font-semibold">{{ __('Address') }}</span><textarea wire:model="details.billing_address" rows="2" class="fi-input rounded-lg border px-3 py-2" maxlength="500"></textarea></label>
        <label class="grid gap-1"><span class="text-sm font-semibold">{{ __('Tax number (ABN, VAT, EIN)') }}</span><input type="text" wire:model="details.tax_id" class="fi-input rounded-lg border px-3 py-2" maxlength="40"></label>
        <div class="flex items-end"><x-filament::button type="submit">{{ __('Save') }}</x-filament::button></div>
        @error('details.*')<p class="text-sm text-danger-600 sm:col-span-2">{{ $message }}</p>@enderror
    </form>

    {{ $this->table }}
</x-filament-panels::page>
