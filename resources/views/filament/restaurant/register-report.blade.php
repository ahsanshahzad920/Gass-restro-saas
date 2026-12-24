@php($money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m))
@php($label = fn ($k) => __(\Illuminate\Support\Str::of((string) $k)->replace('_', ' ')->ucfirst()->toString()))
@php($when = fn ($dt) => $dt ? \App\Support\Branches\LocalTime::of($dt)?->format('j M Y, H:i') : null)
{{-- Show a minus only on a real deduction — never "−$0.00". --}}
@php($neg = fn ($m) => (int) $m === 0 ? $money(0) : '−'.$money((int) $m))
@php($isZ = $session?->closed_at !== null)
{{-- Scalars by query, not relation traversal: this view is also rendered for an open session whose
    relations are not eager-loaded, and lazy loading is prevented outside production. --}}
@php($register = $session ? (string) \App\Models\Register::withTrashed()->whereKey($session->register_id)->value('name') : null)
@php($branchName = $session ? (string) \App\Models\Branch::query()->whereKey($session->branch_id)->value('name') : null)
@php($openedBy = $session?->opened_by_id ? (string) \App\Models\User::query()->whereKey($session->opened_by_id)->value('name') : null)
@php($closedBy = $session?->closed_by_id ? (string) \App\Models\User::query()->whereKey($session->closed_by_id)->value('name') : null)
<div id="z-report" class="grid gap-4 text-sm">
    <header class="grid gap-0.5 border-b border-gray-200 pb-3 dark:border-gray-700">
        <h2 class="text-base font-bold">{{ $isZ ? __('Z report — register close') : __('X report — mid-shift') }}</h2>
        <p class="text-gray-500 dark:text-gray-400">{{ tenant()?->name }}@if ($branchName) · {{ $branchName }}@endif</p>
        <dl class="mt-1 grid grid-cols-2 gap-y-0.5 text-xs text-gray-500 dark:text-gray-400">
            @if ($register)<dt>{{ __('Register') }}</dt><dd class="text-end">{{ $register }}</dd>@endif
            <dt>{{ __('Opened') }}</dt><dd class="text-end">{{ $when($session?->opened_at) }}@if ($openedBy) · {{ $openedBy }}@endif</dd>
            @if ($isZ)<dt>{{ __('Closed') }}</dt><dd class="text-end">{{ $when($session?->closed_at) }}@if ($closedBy) · {{ $closedBy }}@endif</dd>@endif
            <dt>{{ __('Printed') }}</dt><dd class="text-end">{{ \App\Support\Branches\LocalTime::of(now())?->format('j M Y, H:i') }}</dd>
        </dl>
    </header>

    <section class="grid gap-1">
        <h3 class="font-bold">{{ __('Sales') }}</h3>
        <dl class="grid grid-cols-2 gap-y-1">
            <dt>{{ __('Orders') }}</dt><dd class="text-end tabular-nums">{{ $report['orders'] }}</dd>
            <dt>{{ __('Gross sales') }}</dt><dd class="text-end tabular-nums">{{ $money($report['gross_sales']) }}</dd>
            <dt>{{ __('Discounts') }}</dt><dd class="text-end tabular-nums">{{ $neg($report['discounts']) }}</dd>
            <dt>{{ __('Refunds') }}</dt><dd class="text-end tabular-nums">{{ $neg($report['refunds_total']) }}</dd>
            <dt class="font-bold">{{ __('Net sales') }}</dt><dd class="text-end font-bold tabular-nums">{{ $money($report['net_sales']) }}</dd>
            <dt>{{ __('Tips') }}</dt><dd class="text-end tabular-nums">{{ $money($report['tips']) }}</dd>
            @if ($report['unpaid'] > 0)
                <dt>{{ __('Unpaid / on account') }}</dt>
                <dd class="text-end tabular-nums">{{ $money($report['unpaid']) }}
                    <span class="text-gray-400">({{ trans_choice(':count order|:count orders', $report['unpaid_orders'], ['count' => $report['unpaid_orders']]) }})</span></dd>
            @endif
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
                    <dt class="text-danger">{{ __('Refund (:m)', ['m' => $label($method)]) }}</dt><dd class="text-end tabular-nums text-danger">{{ $neg($amount) }}</dd>
                @endforeach
            </dl>
        </section>
    @endif

    <section class="grid gap-1">
        <h3 class="font-bold">{{ __('Cash drawer') }}</h3>
        <dl class="grid grid-cols-2 gap-y-1">
            <dt>{{ __('Opening float') }}</dt><dd class="text-end tabular-nums">{{ $money($report['float']) }}</dd>
            <dt>{{ __('Cash sales') }}</dt><dd class="text-end tabular-nums">{{ $money($report['cash_sales']) }}</dd>
            <dt>{{ __('Cash refunds') }}</dt><dd class="text-end tabular-nums">{{ $neg($report['cash_refunds']) }}</dd>
            <dt>{{ __('Cash put in') }}</dt><dd class="text-end tabular-nums">{{ $money($report['movements_in']) }}</dd>
            <dt>{{ __('Cash taken out') }}</dt><dd class="text-end tabular-nums">{{ $neg($report['movements_out']) }}</dd>
            <dt class="font-bold">{{ __('Expected cash') }}</dt><dd class="text-end font-bold tabular-nums">{{ $money($report['expected']) }}</dd>
            @if ($session?->closed_at)
                <dt>{{ __('Counted') }}</dt><dd class="text-end tabular-nums">{{ $money($session->counted_cash_minor) }}</dd>
                @php($variance = (int) $session->variance_minor)
                <dt class="font-bold">{{ __('Difference') }}</dt>
                <dd @class(['text-end font-bold tabular-nums', 'text-danger' => $variance < 0, 'text-success' => $variance > 0]) >{{ ($variance > 0 ? '+' : '').$money($variance) }}
                    <span class="font-normal">{{ $variance === 0 ? __('(balanced)') : ($variance < 0 ? __('(short)') : __('(over)')) }}</span></dd>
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

    @if ($session)
        <a href="{{ route('panel.registers.report', [tenant()->slug, $session->id]) }}" target="_blank" rel="noopener"
            class="fi-btn fi-btn-size-sm no-print inline-flex items-center justify-center gap-1 rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-semibold dark:border-gray-600">
            {{ __('Print on receipt printer') }}
        </a>
    @endif
</div>
