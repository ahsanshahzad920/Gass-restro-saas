@php
    use App\Filament\Restaurant\Concerns\Money;
    use App\Support\Branches\LocalTime;

    $m = fn ($v) => Money::format((int) $v);
    $branch = $order->branch;
    $bodyW = $width === 58 ? 48 : 72;          // printable width (mm)
    $base = $width === 58 ? 11 : 12.5;          // base font (px)
    $addr = collect([$branch?->city, $branch?->region, $branch?->postal_code])->filter()->implode(' ');
    $typeLabel = ucfirst(str_replace('_', ' ', (string) ($order->type->value ?? $order->type)));
    $balance = $order->balanceDue();
    $captured = $order->capturedMinor();
    $server = $order->createdBy?->name;
    $customer = $order->customer?->name ?? ($order->customer_name ?: null);
    $showCustomer = in_array((string) ($order->type->value ?? $order->type), ['pickup', 'delivery'], true) && filled($customer);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Receipt') }} {{ $order->reference }}</title>
    <style>
        /* A concrete @page size is injected by script before printing (see bottom); "80mm auto" is
           invalid CSS and Chrome drops it, falling back to A4 — the cause of the 2-page print. */
        @page { margin: 0; }
        * { margin: 0; padding: 0; box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        html, body { margin: 0; width: {{ $width }}mm; background: #fff; }
        body {
            width: {{ $width }}mm; padding: 3mm; color: #000;
            font-family: "Courier New", ui-monospace, monospace;
            font-size: {{ $base }}px; line-height: 1.25; font-weight: 500;
            -webkit-font-smoothing: never;
        }
        .c { text-align: center; }
        .b { font-weight: 700; }
        .rname { font-size: {{ $width === 58 ? 16 : 18 }}px; font-weight: 700; }
        .branch { font-weight: 700; }
        .no { font-size: {{ $width === 58 ? 15 : 18 }}px; font-weight: 700; }
        .total { font-size: {{ $width === 58 ? 14 : 16 }}px; font-weight: 700; }
        /* Dashed separator as a border — never a row of "-" characters (those overflow the paper). */
        .hr { border-top: 1px dashed #000; margin: 4px 0; }
        .row { display: flex; justify-content: space-between; gap: 6px; }
        .row > .r { text-align: right; white-space: nowrap; }
        .ind { padding-left: 10px; font-size: {{ $base - 1 }}px; }
        .wrap { overflow-wrap: anywhere; word-break: break-word; }
        .box { border: 1.5px solid #000; padding: 2px 6px; display: inline-block; font-weight: 700; }
        ul { list-style: none; }
    </style>
</head>
<body>
    {{-- Header: restaurant (tenant) name on top, then branch, address, phone, ABN --}}
    <div class="c">
        <div class="rname wrap">{{ tenant()?->name ?? $branch?->name }}</div>
        @if ($branch && $branch->name !== tenant()?->name)<div class="branch wrap">{{ $branch->name }}</div>@endif
        @if ($addr)<div class="wrap">{{ $addr }}</div>@endif
        @if ($branch?->phone)<div>{{ $branch->phone }}</div>@endif
        @if ($branch?->tax_number)<div>ABN {{ $branch->tax_number }}</div>@endif
        @if ($branch?->receipt_header)<div class="wrap" style="margin-top:3px">{{ $branch->receipt_header }}</div>@endif
    </div>
    <div class="hr"></div>

    {{-- Order meta --}}
    <div class="c no">#{{ str_pad((string) $order->daily_number, 2, '0', STR_PAD_LEFT) }} · {{ $typeLabel }}</div>
    <div class="c">{{ $order->reference }}</div>
    @if ($order->table_name)<div class="row"><span>{{ __('Table') }}</span><span class="r b">{{ $order->table_name }}</span></div>@endif
    @if ($showCustomer)<div class="row"><span>{{ __('Customer') }}</span><span class="r wrap">{{ $customer }}</span></div>@endif
    @if ($server)<div class="row"><span>{{ __('Served by') }}</span><span class="r wrap">{{ $server }}</span></div>@endif
    <div class="row"><span>{{ __('Date') }}</span><span class="r">{{ LocalTime::of($order->placed_at)?->format('d M Y g:i A') ?? '—' }}</span></div>
    @if ($reprint)<div class="c b">** {{ __('REPRINT') }} **</div>@endif
    <div class="hr"></div>

    {{-- Items --}}
    <ul>
        @foreach ($order->items as $item)
            <li>
                <div class="row"><span class="wrap">{{ $item->quantity }} × {{ $item->name }}</span><span class="r">{{ $m($item->total_minor) }}</span></div>
                @foreach ($item->addons as $addon)
                    <div class="ind wrap">+ {{ $addon->quantity > 1 ? $addon->quantity.'× ' : '' }}{{ $addon->name }}</div>
                @endforeach
                @if (filled($item->notes))<div class="ind wrap">» {{ $item->notes }}</div>@endif
            </li>
        @endforeach
    </ul>
    <div class="hr"></div>

    {{-- Totals --}}
    <div class="row"><span>{{ __('Subtotal') }}</span><span class="r">{{ $m($order->subtotal_minor) }}</span></div>
    @if (($order->discount_minor ?? 0) > 0)<div class="row"><span>{{ __('Discount') }}</span><span class="r">-{{ $m($order->discount_minor) }}</span></div>@endif
    @if (($order->service_fee_minor ?? 0) > 0)<div class="row"><span>{{ __('Service') }}</span><span class="r">{{ $m($order->service_fee_minor) }}</span></div>@endif
    @if (($order->delivery_fee_minor ?? 0) > 0)<div class="row"><span>{{ __('Delivery') }}</span><span class="r">{{ $m($order->delivery_fee_minor) }}</span></div>@endif
    @if (($order->tip_minor ?? 0) > 0)<div class="row"><span>{{ __('Tip') }}</span><span class="r">{{ $m($order->tip_minor) }}</span></div>@endif
    <div class="row total"><span>{{ __('TOTAL') }}</span><span class="r">{{ $m($order->total_minor) }}</span></div>
    @foreach ($order->taxes as $tax)
        <div class="row"><span>{{ $tax->is_inclusive ? __('Includes :name', ['name' => $tax->name]) : $tax->name }}</span><span class="r">{{ $m($tax->amount_minor) }}</span></div>
    @endforeach
    <div class="hr"></div>

    {{-- Payments --}}
    @foreach ($order->payments->where('status', \App\Enums\PaymentStatus::Paid) as $p)
        <div class="row"><span>{{ __(ucfirst(str_replace('_', ' ', (string) $p->method))) }}</span><span class="r">{{ $m($p->amount_minor) }}</span></div>
        @if ($p->method === 'cash' && $p->tendered_minor !== null && $p->tendered_minor > $p->amount_minor)
            <div class="row"><span>{{ __('Change') }}</span><span class="r">{{ $m($p->tendered_minor - $p->amount_minor) }}</span></div>
        @endif
    @endforeach
    @if (($order->refunded_minor ?? 0) > 0)<div class="row"><span>{{ __('Refunded') }}</span><span class="r">-{{ $m($order->refunded_minor) }}</span></div>@endif
    <div class="c" style="margin-top:4px">
        @if ($balance > 0)
            <span class="box">{{ __('UNPAID') }} · {{ $m($balance) }}</span>
        @elseif ($captured > 0)
            <span class="box">{{ __('PAID') }}</span>
        @endif
    </div>

    {{-- Footer --}}
    @if ($branch?->receipt_footer)
        <div class="hr"></div>
        <div class="c wrap">{{ $branch->receipt_footer }}</div>
    @endif

    <script>
        window.addEventListener('load', function () {
            try {
                var pxPerMm = 96 / 25.4;
                var h = Math.ceil(document.body.scrollHeight / pxPerMm) + 5; // + cutter margin
                var s = document.createElement('style');
                s.textContent = '@page { size: {{ $width }}mm ' + h + 'mm; margin: 0; }';
                document.head.appendChild(s);
            } catch (e) {}
            @unless ($preview) window.focus(); window.print(); @endunless
        });
    </script>
</body>
</html>
