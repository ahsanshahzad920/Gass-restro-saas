@php($money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m))
@php($label = fn ($k) => __(\Illuminate\Support\Str::of((string) $k)->replace('_', ' ')->ucfirst()->toString()))
<div id="z-report" class="grid gap-4 text-sm">
    <section class="grid gap-1">
        <h3 class="font-bold">{{ __('Sales') }}</h3>
        <dl class="grid grid-cols-2 gap-y-1">
            <dt>{{ __('Orders') }}</dt><dd class="text-end tabular-nums">{{ $report['orders'] }}</dd>
            <dt>{{ __('Gross sales') }}</dt><dd class="text-end tabular-nums">{{ $money($report['gross_sales']) }}</dd>
            <dt>{{ __('Discounts') }}</dt><dd class="text-end tabular-nums">−{{ $money($report['discounts']) }}</dd>
            <dt>{{ __('Tips') }}</dt><dd class="text-end tabular-nums">{{ $money($report['tips']) }}</dd>
        </dl>
    </section>

    @if ($report['sales_by_type'] !== [])
        <section class="grid gap-1">
            <h3 class="font-bold">{{ __('Sales by order type') }}</h3>
            <dl class="grid grid-cols-2 gap-y-1">
                @foreach ($report['sales_by_type'] as $type => $amount)
                    <dt>{{ $label($type) }}</dt><dd class="text-end tabular-nums">{{ $money($amount) }}</dd>
                @endforeach
            </dl>
        </section>
    @endif

    @if ($report['payments_by_method'] !== [])
        <section class="grid gap-1">
            <h3 class="font-bold">{{ __('Takings by method') }}</h3>
            <dl class="grid grid-cols-2 gap-y-1">
                @foreach ($report['payments_by_method'] as $method => $amount)
                    <dt>{{ $label($method) }}</dt><dd class="text-end tabular-nums">{{ $money($amount) }}</dd>
                @endforeach
                @foreach ($report['refunds_by_method'] as $method => $amount)
                    <dt class="text-danger">{{ __('Refund (:m)', ['m' => $label($method)]) }}</dt><dd class="text-end tabular-nums text-danger">−{{ $money($amount) }}</dd>
                @endforeach
            </dl>
        </section>
    @endif

    <section class="grid gap-1">
        <h3 class="font-bold">{{ __('Cash drawer') }}</h3>
        <dl class="grid grid-cols-2 gap-y-1">
            <dt>{{ __('Opening float') }}</dt><dd class="text-end tabular-nums">{{ $money($report['float']) }}</dd>
            <dt>{{ __('Cash sales') }}</dt><dd class="text-end tabular-nums">{{ $money($report['cash_sales']) }}</dd>
            <dt>{{ __('Cash refunds') }}</dt><dd class="text-end tabular-nums">−{{ $money($report['cash_refunds']) }}</dd>
            <dt>{{ __('Cash put in') }}</dt><dd class="text-end tabular-nums">{{ $money($report['movements_in']) }}</dd>
            <dt>{{ __('Cash taken out') }}</dt><dd class="text-end tabular-nums">−{{ $money($report['movements_out']) }}</dd>
            <dt class="font-bold">{{ __('Expected cash') }}</dt><dd class="text-end font-bold tabular-nums">{{ $money($report['expected']) }}</dd>
            @if ($session?->closed_at)
                <dt>{{ __('Counted') }}</dt><dd class="text-end tabular-nums">{{ $money($session->counted_cash_minor) }}</dd>
                <dt class="font-bold">{{ __('Difference') }}</dt><dd class="text-end font-bold tabular-nums">{{ $money($session->variance_minor) }}</dd>
            @endif
        </dl>
    </section>

    @if (! empty($report['denominations']))
        <section class="grid gap-1">
            <h3 class="font-bold">{{ __('Denominations counted') }}</h3>
            <dl class="grid grid-cols-2 gap-y-1">
                @foreach ($report['denominations'] as $value => $count)
                    <dt>{{ $money($value) }} × {{ $count }}</dt><dd class="text-end tabular-nums">{{ $money((int) $value * (int) $count) }}</dd>
                @endforeach
            </dl>
        </section>
    @endif

    <button type="button" class="fi-btn fi-btn-size-sm no-print inline-flex items-center justify-center gap-1 rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-semibold dark:border-gray-600" onclick="(function(el){const r=el.closest('#z-report');const w=window.open('','_blank','width=380');w.document.write('<pre style=\'font:13px ui-monospace,monospace;padding:12px\'>'+r.innerText.replace('{{ __('Print') }}','')+'</pre>');w.document.close();w.focus();w.print();})(this)">
        {{ __('Print') }}
    </button>
</div>
