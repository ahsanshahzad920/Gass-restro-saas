@php($money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m))
<div class="grid gap-6">
    @if ($customer->notes)<x-ui.alert tone="accent" :title="__('Notes')">{{ $customer->notes }}</x-ui.alert>@endif
    <section aria-labelledby="hist-orders">
        <h3 id="hist-orders" class="font-bold">{{ __('Orders') }}</h3>
        <ul class="mt-2 grid gap-1">
            @forelse ($orders as $order)
                <li class="flex justify-between gap-4 border-b border-line pb-1"><span>{{ \App\Support\Branches\LocalTime::of($order->placed_at)?->format('d M Y') }} · {{ $order->reference }} · {{ __(ucfirst($order->status->value)) }}</span><span class="tabular-nums">{{ $money($order->total_minor) }}</span></li>
            @empty
                <li class="text-ink-soft">{{ __('No orders yet.') }}</li>
            @endforelse
        </ul>
    </section>
    <section aria-labelledby="hist-points">
        <h3 id="hist-points" class="font-bold">{{ __('Points') }} · {{ $customer->points_balance }}</h3>
        <ul class="mt-2 grid gap-1">
            @forelse ($points as $txn)
                <li class="flex justify-between gap-4 border-b border-line pb-1"><span>{{ \App\Support\Branches\LocalTime::of($txn->created_at)?->format('d M Y') }} · {{ __(ucfirst($txn->type)) }} @if ($txn->note)· {{ $txn->note }}@endif</span><span class="tabular-nums">{{ $txn->points > 0 ? '+' : '' }}{{ $txn->points }}</span></li>
            @empty
                <li class="text-ink-soft">{{ __('No points yet.') }}</li>
            @endforelse
        </ul>
    </section>
</div>
