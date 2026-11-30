@php($money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m))
<dl class="grid grid-cols-2 gap-y-1">
    <dt>{{ __('Orders') }}</dt><dd class="text-end tabular-nums">{{ $report['orders'] }}</dd>
    <dt>{{ __('Opening float') }}</dt><dd class="text-end tabular-nums">{{ $money($report['float']) }}</dd>
    <dt>{{ __('Cash sales') }}</dt><dd class="text-end tabular-nums">{{ $money($report['cash_sales']) }}</dd>
    <dt>{{ __('Cash refunds') }}</dt><dd class="text-end tabular-nums">−{{ $money($report['cash_refunds']) }}</dd>
    <dt>{{ __('Cash put in') }}</dt><dd class="text-end tabular-nums">{{ $money($report['movements_in']) }}</dd>
    <dt>{{ __('Cash taken out') }}</dt><dd class="text-end tabular-nums">−{{ $money($report['movements_out']) }}</dd>
    <dt class="font-bold">{{ __('Expected cash') }}</dt><dd class="text-end font-bold tabular-nums">{{ $money($report['expected']) }}</dd>
    <dt>{{ __('Card') }}</dt><dd class="text-end tabular-nums">{{ $money($report['card']) }}</dd>
    @if ($session?->closed_at)
        <dt>{{ __('Counted') }}</dt><dd class="text-end tabular-nums">{{ $money($session->counted_cash_minor) }}</dd>
        <dt class="font-bold">{{ __('Difference') }}</dt><dd class="text-end font-bold tabular-nums">{{ $money($session->variance_minor) }}</dd>
    @endif
</dl>
