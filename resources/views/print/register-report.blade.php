@php
    use App\Filament\Restaurant\Concerns\Money;
    use App\Models\Branch;
    use App\Models\Register;
    use App\Models\User;
    use App\Support\Branches\LocalTime;

    $m = fn ($v) => Money::format((int) $v);
    $neg = fn ($v) => (int) $v === 0 ? $m(0) : '-'.$m($v);
    $base = $width === 58 ? 11 : 12.5;
    $isZ = $session->closed_at !== null;

    // Scalars by query (the open-session path has no eager-loaded relations, and lazy loading is prevented).
    $register = (string) Register::withTrashed()->whereKey($session->register_id)->value('name');
    $branch = Branch::query()->whereKey($session->branch_id)->first(['name', 'city', 'region', 'postal_code', 'phone', 'tax_number']);
    $openedBy = $session->opened_by_id ? (string) User::query()->whereKey($session->opened_by_id)->value('name') : null;
    $closedBy = $session->closed_by_id ? (string) User::query()->whereKey($session->closed_by_id)->value('name') : null;
    $when = fn ($dt) => $dt ? LocalTime::of($dt)?->format('d M Y g:i A') : null;
    $label = fn ($k) => __(\Illuminate\Support\Str::of((string) $k)->replace('_', ' ')->ucfirst()->toString());
    $variance = $isZ ? (int) $session->variance_minor : null;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $isZ ? __('Z report') : __('X report') }} · {{ $register }}</title>
    <style>
        @page { margin: 0; }
        * { margin: 0; padding: 0; box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        html, body { margin: 0; width: {{ $width }}mm; background: #fff; }
        body {
            width: {{ $width }}mm; padding: 3mm; color: #000;
            font-family: "Courier New", ui-monospace, monospace;
            font-size: {{ $base }}px; line-height: 1.25; font-weight: 500; -webkit-font-smoothing: never;
        }
        .c { text-align: center; }
        .b { font-weight: 700; }
        .rname { font-size: {{ $width === 58 ? 16 : 18 }}px; font-weight: 700; }
        .kind { font-size: {{ $width === 58 ? 14 : 16 }}px; font-weight: 700; }
        .hr { border-top: 1px dashed #000; margin: 4px 0; }
        .row { display: flex; justify-content: space-between; gap: 6px; }
        .row > .r { text-align: right; white-space: nowrap; }
        .total { font-weight: 700; }
        .wrap { overflow-wrap: anywhere; word-break: break-word; }
        .box { border: 1.5px solid #000; padding: 2px 6px; display: inline-block; font-weight: 700; }
        h3 { font-size: {{ $base }}px; font-weight: 700; margin-top: 2px; }
    </style>
</head>
<body>
    <div class="c">
        <div class="rname wrap">{{ tenant()?->name ?? $branch?->name }}</div>
        @if ($branch && $branch->name !== tenant()?->name)<div class="b wrap">{{ $branch->name }}</div>@endif
        <div class="kind">{{ $isZ ? __('Z REPORT — CLOSE') : __('X REPORT — MID-SHIFT') }}</div>
    </div>
    <div class="hr"></div>

    <div class="row"><span>{{ __('Register') }}</span><span class="r b wrap">{{ $register }}</span></div>
    <div class="row"><span>{{ __('Opened') }}</span><span class="r">{{ $when($session->opened_at) }}</span></div>
    @if ($openedBy)<div class="row"><span></span><span class="r wrap">{{ $openedBy }}</span></div>@endif
    @if ($isZ)
        <div class="row"><span>{{ __('Closed') }}</span><span class="r">{{ $when($session->closed_at) }}</span></div>
        @if ($closedBy)<div class="row"><span></span><span class="r wrap">{{ $closedBy }}</span></div>@endif
    @endif
    <div class="row"><span>{{ __('Printed') }}</span><span class="r">{{ LocalTime::of(now())?->format('d M Y g:i A') }}</span></div>
    <div class="hr"></div>

    <h3>{{ __('Sales') }}</h3>
    <div class="row"><span>{{ __('Orders') }}</span><span class="r">{{ $report['orders'] }}</span></div>
    <div class="row"><span>{{ __('Gross sales') }}</span><span class="r">{{ $m($report['gross_sales']) }}</span></div>
    <div class="row"><span>{{ __('Discounts') }}</span><span class="r">{{ $neg($report['discounts']) }}</span></div>
    <div class="row"><span>{{ __('Refunds') }}</span><span class="r">{{ $neg($report['refunds_total']) }}</span></div>
    <div class="row total"><span>{{ __('Net sales') }}</span><span class="r">{{ $m($report['net_sales']) }}</span></div>
    <div class="row"><span>{{ __('Tips') }}</span><span class="r">{{ $m($report['tips']) }}</span></div>
    @if ($report['unpaid'] > 0)
        <div class="row"><span>{{ __('Unpaid / on account') }}</span><span class="r">{{ $m($report['unpaid']) }} ({{ $report['unpaid_orders'] }})</span></div>
    @endif

    @if ($report['sales_by_type'] !== [])
        <div class="hr"></div>
        <h3>{{ __('By order type') }}</h3>
        @foreach ($report['sales_by_type'] as $type => $amount)
            <div class="row"><span>{{ $label($type) }}</span><span class="r">{{ $m($amount) }}</span></div>
        @endforeach
    @endif

    @if ($report['payments_by_method'] !== [])
        <div class="hr"></div>
        <h3>{{ __('Takings by method') }}</h3>
        @foreach ($report['payments_by_method'] as $method => $amount)
            <div class="row"><span>{{ $label($method) }}</span><span class="r">{{ $m($amount) }}</span></div>
        @endforeach
        @foreach ($report['refunds_by_method'] as $method => $amount)
            <div class="row"><span>{{ __('Refund (:m)', ['m' => $label($method)]) }}</span><span class="r">{{ $neg($amount) }}</span></div>
        @endforeach
    @endif

    <div class="hr"></div>
    <h3>{{ __('Cash drawer') }}</h3>
    <div class="row"><span>{{ __('Opening float') }}</span><span class="r">{{ $m($report['float']) }}</span></div>
    <div class="row"><span>{{ __('Cash sales') }}</span><span class="r">{{ $m($report['cash_sales']) }}</span></div>
    <div class="row"><span>{{ __('Cash refunds') }}</span><span class="r">{{ $neg($report['cash_refunds']) }}</span></div>
    <div class="row"><span>{{ __('Cash put in') }}</span><span class="r">{{ $m($report['movements_in']) }}</span></div>
    <div class="row"><span>{{ __('Cash taken out') }}</span><span class="r">{{ $neg($report['movements_out']) }}</span></div>
    <div class="row total"><span>{{ __('Expected cash') }}</span><span class="r">{{ $m($report['expected']) }}</span></div>
    @if ($isZ)
        <div class="row"><span>{{ __('Counted') }}</span><span class="r">{{ $m($session->counted_cash_minor) }}</span></div>
        <div class="row total"><span>{{ __('Difference') }}</span><span class="r">{{ ($variance > 0 ? '+' : '').$m($variance) }} {{ $variance === 0 ? __('(balanced)') : ($variance < 0 ? __('(short)') : __('(over)')) }}</span></div>
    @endif

    @if (! empty($report['denominations']))
        <div class="hr"></div>
        <h3>{{ __('Denominations counted') }}</h3>
        @foreach ($report['denominations'] as $value => $count)
            <div class="row"><span>{{ $m($value) }} × {{ $count }}</span><span class="r">{{ $m((int) $value * (int) $count) }}</span></div>
        @endforeach
    @endif

    <div class="c" style="margin-top:6px"><span class="box">{{ $isZ ? __('Z') : __('X') }} · {{ LocalTime::of($session->opened_at)?->format('d/m/Y') }}</span></div>

    <script>
        window.addEventListener('load', function () {
            try {
                var pxPerMm = 96 / 25.4;
                var h = Math.ceil(document.body.scrollHeight / pxPerMm) + 5;
                var s = document.createElement('style');
                s.textContent = '@page { size: {{ $width }}mm ' + h + 'mm; margin: 0; }';
                document.head.appendChild(s);
            } catch (e) {}
            @unless ($preview) window.focus(); window.print(); @endunless
        });
    </script>
</body>
</html>
