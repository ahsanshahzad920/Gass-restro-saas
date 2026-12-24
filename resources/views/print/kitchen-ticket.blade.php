@php
    use App\Support\Branches\LocalTime;

    $bodyW = $width === 58 ? 48 : 72;
    $base = $width === 58 ? 12 : 13;
    $typeLabel = ucfirst(str_replace('_', ' ', (string) ($order->type->value ?? $order->type)));
    $server = $order->createdBy?->name;
    $stationLabel = filled($station) ? strtoupper((string) $station) : __('ALL STATIONS');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Kitchen') }} {{ $order->reference }}</title>
    <style>
        @page { margin: 0; }
        * { margin: 0; padding: 0; box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        html, body { margin: 0; width: {{ $width }}mm; background: #fff; }
        body {
            width: {{ $width }}mm; padding: 3mm; color: #000;
            font-family: "Courier New", ui-monospace, monospace; font-size: {{ $base }}px; line-height: 1.3; font-weight: 700;
            -webkit-font-smoothing: never;
        }
        .c { text-align: center; }
        .station { font-size: {{ $width === 58 ? 14 : 16 }}px; }
        .huge { font-size: {{ $width === 58 ? 20 : 24 }}px; font-weight: 800; }
        .hr { border-top: 1px dashed #000; margin: 4px 0; }
        .qty { display: inline-block; min-width: 2.2em; }
        .item { font-size: {{ $base + 2 }}px; margin-top: 4px; }
        .mod { padding-left: 1.2em; color: #000; }
        /* Allergy / notes stand out via an inverted block — still pure black/white for thermal. */
        .note { background: #000; color: #fff; display: inline-block; padding: 1px 4px; }
        .wrap { overflow-wrap: anywhere; word-break: break-word; }
        ul { list-style: none; }
    </style>
</head>
<body>
    <div class="c station">[ {{ $stationLabel }} ]</div>
    <div class="c huge">#{{ str_pad((string) $order->daily_number, 2, '0', STR_PAD_LEFT) }}@if ($order->table_name) · {{ strtoupper($order->table_name) }}@endif</div>
    <div class="c station">{{ strtoupper($typeLabel) }}</div>
    <div class="c">{{ LocalTime::of($order->placed_at)?->format('d M g:i A') ?? '—' }}@if ($server) · {{ $server }}@endif</div>
    <div class="hr"></div>

    <ul>
        @foreach ($order->items as $item)
            <li class="item wrap"><span class="qty">{{ $item->quantity }}×</span>{{ strtoupper($item->name) }}
                @foreach ($item->addons as $addon)
                    <div class="mod wrap">+ {{ $addon->quantity > 1 ? $addon->quantity.'× ' : '' }}{{ $addon->name }}</div>
                @endforeach
                @if (filled($item->notes))<div><span class="note wrap">» {{ strtoupper($item->notes) }}</span></div>@endif
            </li>
        @endforeach
    </ul>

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
