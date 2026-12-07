@php
    $order = $this->order();
    $format = \App\Support\Money\MoneyFormat::for(tenant());
    $progress = $this->progress($order);
    $eta = $this->eta($order);
    $tz = \App\Support\Branches\BusinessDay::timezone($order->branch);
    $time = fn ($at) => $at->setTimezone($tz)->format(app()->getLocale() === 'en' ? 'g:i a' : 'H:i');
    $phone = $order->branch?->phone;
    $cancelled = $progress['at'] < 0;
    $done = $order->status->isFinal();
    // "Add to calendar": a one-event .ics for the pickup time.
    $ics = $eta && ! $done ? implode("\r\n", [
        'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Dine In//Order//EN', 'BEGIN:VEVENT',
        'UID:'.$order->reference.'@'.request()->getHost(), 'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
        'DTSTART:'.$eta->utc()->format('Ymd\THis\Z'), 'DTEND:'.$eta->utc()->addMinutes(15)->format('Ymd\THis\Z'),
        'SUMMARY:'.str_replace([',', ';', "\n"], ['\,', '\;', ' '], __('Pick up order #:n at :name', ['n' => $order->daily_number, 'name' => tenant()->name])),
        'END:VEVENT', 'END:VCALENDAR',
    ]) : null;
@endphp
<div class="ot" @unless ($done) wire:poll.15s.visible @endunless>
    <header class="ot-head">
        <p class="ot-kicker">{{ __('Order #:n', ['n' => $order->daily_number]) }} · {{ $order->type->label() }}@if ($order->table_name) · {{ __('Table :name', ['name' => $order->table_name]) }}@endif</p>
        <h1 class="ot-title">
            @if ($cancelled){{ __('This order was cancelled') }}
            @elseif ($order->status === \App\Enums\OrderStatus::AwaitingPayment){{ __('Waiting for your payment') }}
            @elseif ($order->status === \App\Enums\OrderStatus::Completed){{ __('Enjoy your meal!') }}
            @elseif ($progress['at'] === 2){{ $order->type === \App\Enums\OrderType::Delivery ? __('Your order is on the way') : __('Your order is ready') }}
            @elseif ($progress['at'] === 1){{ __('The kitchen is preparing your order') }}
            @else{{ __('Thank you! We have your order') }}@endif
        </h1>
        @if ($eta)
            <p class="ot-eta"><x-ui.icon name="clock" class="size-5" />{{ $order->scheduled_for ? __('Ready at :time', ['time' => $time($eta)]) : __('Ready around :time', ['time' => $time($eta)]) }}</p>
        @endif
        @if ($cancelled && $order->cancel_reason)<p class="ot-eta">{{ $order->cancel_reason }}</p>@endif
    </header>

    @unless ($cancelled)
        <ol class="ot-steps" aria-label="{{ __('Order progress') }}">
            @foreach ($progress['steps'] as $n => $step)
                <li @class(['ot-step', 'is-done' => $n < $progress['at'] || $order->status === \App\Enums\OrderStatus::Completed, 'is-now' => $n === $progress['at'] && ! $done]) @if ($n === $progress['at']) aria-current="step" @endif>
                    <span class="ot-dot" aria-hidden="true"><x-ui.icon :name="['bell', 'chef-hat', $order->type === \App\Enums\OrderType::Delivery ? 'bike' : 'package', 'circle-check'][$n]" class="size-5" /></span>
                    <span class="ot-step-label">{{ $step }}</span>
                </li>
            @endforeach
        </ol>
        @if ($order->type === \App\Enums\OrderType::Delivery && ($order->courier_name || $order->delivery_tracking_url))
            <p class="ot-eta"><x-ui.icon name="bike" class="size-5" />{{ $order->courier_name ? __(':name is your Uber courier', ['name' => $order->courier_name]) : __('Your Uber courier is on the way') }}
                @if ($order->delivery_tracking_url)· <a href="{{ $order->delivery_tracking_url }}" target="_blank" rel="noopener" class="underline">{{ __('Track on Uber') }}</a>@endif</p>
        @endif
        @unless ($done)<p class="ot-live" role="status"><span class="mp-dot" aria-hidden="true"></span>{{ __('This page updates by itself.') }}</p>@endunless
    @endunless

    <div class="ot-actions">
        @if ($order->status === \App\Enums\OrderStatus::AwaitingPayment && $this->mine($order))<a href="{{ route('tenant.site.checkout', ['order' => $order->reference]) }}" class="co-place ot-cta">{{ __('Pay now') }}</a>@endif
        @if ($phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}" class="btn btn-quiet min-h-11"><x-ui.icon name="phone" class="size-4" />{{ __('Call the restaurant') }}</a>@endif
        @if ($ics)<a href="data:text/calendar;charset=utf-8,{{ rawurlencode($ics) }}" download="order-{{ $order->daily_number }}.ics" class="btn btn-quiet min-h-11"><x-ui.icon name="calendar-plus" class="size-4" />{{ __('Add to calendar') }}</a>@endif
        <a href="{{ route('tenant.site.menu') }}" class="co-place ot-cta">{{ __('Back to menu') }}</a>
    </div>

    <section class="co-sum ot-sum" aria-labelledby="ot-items">
        <h2 id="ot-items" class="co-h">{{ __('Your order') }}</h2>
        <ul class="co-lines">
            @foreach ($order->items as $line)
                <li class="co-line">
                    <div class="min-w-0">
                        <p class="co-line-name">{{ $line->quantity }} × {{ $line->name }}</p>
                        @php $sub = collect([$line->variation_name])->merge($line->addons->pluck('name'))->filter()->implode(' · ') @endphp
                        @if ($sub !== '')<p class="co-line-sub">{{ $sub }}</p>@endif
                    </div>
                    <x-money :minor="$line->total_minor" :format="$format" class="co-line-price" />
                </li>
            @endforeach
        </ul>
        <dl class="co-totals">
            <div><dt>{{ __('Subtotal') }}</dt><dd><x-money :minor="$order->subtotal_minor" :format="$format" /></dd></div>
            @if ($order->discount_minor > 0)<div class="is-discount"><dt>{{ $order->coupon_code ?: __('Discount') }}</dt><dd>−<x-money :minor="$order->discount_minor" :format="$format" /></dd></div>@endif
            @if ($order->tax_minor > 0)<div><dt>{{ __('Tax') }}</dt><dd><x-money :minor="$order->tax_minor" :format="$format" /></dd></div>@endif
            @if ($order->delivery_fee_minor > 0)<div><dt>{{ __('Delivery') }}</dt><dd><x-money :minor="$order->delivery_fee_minor" :format="$format" /></dd></div>@endif
            @if ($order->tip_minor > 0)<div><dt>{{ __('Tip') }}</dt><dd><x-money :minor="$order->tip_minor" :format="$format" /></dd></div>@endif
            <div class="is-total"><dt>{{ __('Total') }}@if ($order->tax_included_minor > 0) <small>({{ __('incl. :tax tax', ['tax' => $format->format($order->tax_included_minor)]) }})</small>@endif</dt><dd><x-money :minor="$order->total_minor" :format="$format" /></dd></div>
        </dl>
        @if ($this->mine($order) && $order->customer_id === null && ! auth('customer')->check())
            <p class="co-nudge"><x-ui.icon name="gift" class="size-4" /><a href="{{ route('tenant.register') }}">{{ __('Create an account') }}</a> {{ __('to collect points on your next order.') }}</p>
        @endif
    </section>
</div>
