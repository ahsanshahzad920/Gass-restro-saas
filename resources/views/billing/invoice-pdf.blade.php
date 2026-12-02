<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $invoice->number }}</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1d2433; margin: 0; }
    .wrap { padding: 36px 40px; }
    h1 { font-size: 22px; margin: 0 0 4px; color: #d8432b; }
    table { width: 100%; border-collapse: collapse; }
    .meta td { vertical-align: top; padding: 0; }
    .muted { color: #6b7280; }
    .lines { margin-top: 28px; }
    .lines th { text-align: left; border-bottom: 2px solid #1d2433; padding: 8px 6px; font-size: 10px; text-transform: uppercase; letter-spacing: .04em; }
    .lines td { border-bottom: 1px solid #e5e7eb; padding: 10px 6px; }
    .num { text-align: right; }
    .totals { margin-top: 14px; width: 46%; margin-left: 54%; }
    .totals td { padding: 5px 6px; }
    .totals .grand td { border-top: 2px solid #1d2433; font-weight: bold; font-size: 13px; }
    .stamp { display: inline-block; margin-top: 8px; padding: 3px 10px; border: 2px solid #15803d; color: #15803d; font-weight: bold; border-radius: 4px; }
    .foot { margin-top: 40px; font-size: 9px; }
</style>
</head>
<body><div class="wrap">
    @php
        $money = fn (int $minor): string => (new \App\Support\Money\Money($minor, $invoice->currency_code))->format();
        $to = $invoice->billing_details;
        $refunded = (int) $invoice->payments->sum('refunded_minor');
        $ps = app(\App\Support\Settings\PlatformSettings::class);
        $labels = collect(preg_split('/\R/', (string) $ps->get('billing.tax_labels')))->mapWithKeys(fn ($l) => str_contains($l, '=') ? [strtoupper(trim(\Illuminate\Support\Str::before($l, '='))) => trim(\Illuminate\Support\Str::after($l, '='))] : [])->all();
        $buyerTaxLabel = $labels[strtoupper((string) ($to['country'] ?? ''))] ?? __('Tax number');
        $terms = $ps->get('billing.payment_terms');
        // GST applies to Australian customers when the GST setting is on; it is a tax invoice only when the seller's tax number (ABN) is set too.
        $gst = ($to['country'] ?? '') === 'AU' && $ps->get('billing.gst_au') === '1';
        $gstRate = (int) $ps->get('billing.gst_rate', '10');
        $gstMinor = $invoice->tax_minor > 0 ? $invoice->tax_minor : (int) round($invoice->total_minor * $gstRate / (100 + $gstRate));
        $taxInvoice = $gst && filled($seller['tax_id']);
        $country = filled($to['country'] ?? null) ? (function_exists('locale_get_display_region') ? (locale_get_display_region('-'.$to['country'], app()->getLocale()) ?: $to['country']) : $to['country']) : null;
    @endphp
    <table class="meta"><tr>
        <td>
            <h1>{{ $taxInvoice ? __('Tax invoice') : __('Invoice') }}</h1>
            <div class="muted">{{ $invoice->number }}</div>
            @if ($invoice->status === \App\Enums\InvoiceStatus::Paid)<div class="stamp">{{ $refunded > 0 ? __('Paid · refunded :amount', ['amount' => $money($refunded)]) : __('Paid') }}</div>@endif
        </td>
        <td class="num">
            <strong>{{ $seller['name'] }}</strong><br>
            @if ($seller['address']){!! nl2br(e($seller['address'])) !!}<br>@endif
            @if ($seller['tax_id']){{ $gst ? 'ABN' : __('Tax number') }}: {{ $seller['tax_id'] }}<br>@endif
            @if ($seller['email']){{ $seller['email'] }}@endif
        </td>
    </tr></table>

    <table class="meta" style="margin-top: 26px"><tr>
        <td>
            <div class="muted">{{ __('Billed to') }}</div>
            <strong>{{ $to['name'] ?? '' }}</strong><br>
            @if (! empty($to['address'])){!! nl2br(e($to['address'])) !!}<br>@endif
            @if (! empty($to['tax_id'])){{ $buyerTaxLabel }}: {{ $to['tax_id'] }}<br>@endif
            @if ($country){{ $country }}<br>@endif
            {{ $to['email'] ?? '' }}
        </td>
        <td class="num">
            <div class="muted">{{ __('Issued') }}</div>{{ $invoice->issued_at?->toFormattedDateString() }}
            @if ($invoice->paid_at)<div class="muted" style="margin-top:6px">{{ __('Paid') }}</div>{{ $invoice->paid_at->toFormattedDateString() }}@endif
        </td>
    </tr></table>

    <table class="lines">
        <thead><tr><th>{{ __('Description') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
        <tbody>
            @foreach ($invoice->items as $item)
                <tr><td>{{ $item->description }}</td><td class="num">{{ $item->quantity }}</td><td class="num">{{ $money($item->total_minor) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>{{ __('Subtotal') }}</td><td class="num">{{ $money($invoice->subtotal_minor) }}</td></tr>
        @if ($invoice->discount_minor > 0)<tr><td>{{ __('Discount') }}</td><td class="num">−{{ $money($invoice->discount_minor) }}</td></tr>@endif
        @if (! $gst && $invoice->tax_minor > 0)<tr><td>{{ __('Tax') }}</td><td class="num">{{ $money($invoice->tax_minor) }}</td></tr>@endif
        <tr class="grand"><td>{{ __('Total') }} ({{ $invoice->currency_code }})</td><td class="num">{{ $money($invoice->total_minor) }}</td></tr>
        @if ($gst)<tr><td colspan="2" class="num muted">{{ __('Includes GST of :amount', ['amount' => $money($gstMinor)]) }}</td></tr>@endif
    </table>

    @if ($terms)<p class="foot" style="margin-top: 24px; white-space: pre-line">{{ $terms }}</p>@endif
    <p class="foot muted">{{ __('Thank you for using :app.', ['app' => config('app.name')]) }}</p>
</div></body>
</html>
