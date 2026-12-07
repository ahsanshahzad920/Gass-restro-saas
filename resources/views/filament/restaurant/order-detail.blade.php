@php($money = fn ($minor) => \App\Filament\Restaurant\Concerns\Money::format((int) $minor))
<div class="grid gap-6">
    <dl class="grid grid-cols-2 gap-x-6 gap-y-2">
        <dt class="text-ink-soft">{{ __('Number') }}</dt><dd>#{{ str_pad((string) $order->daily_number, 2, '0', STR_PAD_LEFT) }} · {{ $order->business_date }}</dd>
        <dt class="text-ink-soft">{{ __('Branch') }}</dt><dd>{{ $order->branch?->name }}</dd>
        <dt class="text-ink-soft">{{ __('Customer') }}</dt><dd>{{ $order->customer?->name ?? $order->customer_name ?? '—' }}</dd>
        @if ($order->table_name)<dt class="text-ink-soft">{{ __('Table') }}</dt><dd>{{ $order->table_name }}</dd>@endif
        @if ($order->delivery_address)<dt class="text-ink-soft">{{ __('Deliver to') }}</dt><dd>{{ collect([$order->delivery_address['street'] ?? null, $order->delivery_address['street2'] ?? null, $order->delivery_address['city'] ?? null, $order->delivery_address['postcode'] ?? null])->filter()->implode(', ') }}</dd>@endif
        @if ($order->delivery_provider_id || $order->delivery_error)<dt class="text-ink-soft">{{ __('Uber delivery') }}</dt><dd>{{ $order->delivery_error ? __('Not booked: :e', ['e' => $order->delivery_error]) : __(ucfirst(str_replace('_', ' ', (string) $order->delivery_status))) }}@if ($order->courier_name) · {{ $order->courier_name }}@endif @if ($order->delivery_tracking_url)· <a href="{{ $order->delivery_tracking_url }}" target="_blank" rel="noopener" class="underline">{{ __('Track') }}</a>@endif</dd>@endif
        @if ($order->notes)<dt class="text-ink-soft">{{ __('Notes') }}</dt><dd>{{ $order->notes }}</dd>@endif
    </dl>

    <section aria-labelledby="order-items">
        <h3 id="order-items" class="font-bold">{{ __('Items') }}</h3>
        <ul class="mt-2 grid gap-2">
            @foreach ($order->items as $item)
                <li class="flex justify-between gap-4 border-b border-line pb-2">
                    <div>
                        <p>{{ $item->quantity }} × {{ $item->name }} @if ($item->variation_name)<span class="text-ink-soft">({{ $item->variation_name }})</span>@endif</p>
                        @foreach ($item->addons as $addon)<p class="text-ink-soft">+ {{ $addon->quantity > 1 ? $addon->quantity.' × ' : '' }}{{ $addon->name }}</p>@endforeach
                        @if ($item->notes)<p class="text-ink-soft">“{{ $item->notes }}”</p>@endif
                        <p class="text-ink-soft">{{ __('Tax :rate%', ['rate' => rtrim(rtrim((string) $item->tax_rate, '0'), '.')]) }} · {{ __(ucfirst($item->kitchen_status)) }}</p>
                    </div>
                    <bdi class="tabular-nums">{{ $money($item->total_minor) }}</bdi>
                </li>
            @endforeach
        </ul>
        <dl class="mt-3 grid grid-cols-2 gap-y-1">
            <dt>{{ __('Subtotal') }}</dt><dd class="text-end tabular-nums">{{ $money($order->subtotal_minor) }}</dd>
            @if ($order->discount_minor)<dt>{{ __('Discount') }} @if ($order->coupon_code)({{ $order->coupon_code }})@endif</dt><dd class="text-end tabular-nums">−{{ $money($order->discount_minor) }}</dd>@endif
            @foreach ($order->taxes as $tax)<dt>{{ $tax->name }} {{ rtrim(rtrim((string) $tax->rate, '0'), '.') }}% {{ $tax->is_inclusive ? __('included') : '' }}</dt><dd class="text-end tabular-nums">{{ $money($tax->amount_minor) }}</dd>@endforeach
            @if ($order->tip_minor)<dt>{{ __('Tip') }}</dt><dd class="text-end tabular-nums">{{ $money($order->tip_minor) }}</dd>@endif
            <dt class="font-bold">{{ __('Total') }}</dt><dd class="text-end font-bold tabular-nums">{{ $money($order->total_minor) }}</dd>
        </dl>
    </section>

    <section aria-labelledby="order-payments">
        <h3 id="order-payments" class="font-bold">{{ __('Payments') }}</h3>
        @forelse ($order->payments as $payment)
            <p class="mt-1">{{ __(ucfirst($payment->method)) }} · {{ $money($payment->amount_minor) }} · {{ \App\Support\Branches\LocalTime::of($payment->paid_at)?->format('H:i') }}</p>
            @foreach ($payment->refunds as $refund)<p class="ms-4 text-ink-soft">{{ __('Refunded') }} {{ $money($refund->amount_minor) }} · {{ $refund->reason }}</p>@endforeach
        @empty
            <p class="mt-1 text-ink-soft">{{ __('Not paid yet.') }}</p>
        @endforelse
    </section>

    <section aria-labelledby="order-history">
        <h3 id="order-history" class="font-bold">{{ __('Timeline') }}</h3>
        <ol class="mt-2 grid gap-1">
            @foreach ($order->statusHistory->sortBy('id') as $step)
                <li><time class="text-ink-soft">{{ \App\Support\Branches\LocalTime::of($step->created_at)?->format('H:i') }}</time> · {{ __(ucfirst(str_replace('_', ' ', $step->to_status instanceof \BackedEnum ? $step->to_status->value : (string) $step->to_status))) }}@if ($step->user) · {{ $step->user->name }}@endif @if ($step->note) · {{ $step->note }}@endif</li>
            @endforeach
        </ol>
    </section>
</div>
