<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\Invoice;
use App\Support\Settings\PlatformSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/** The PDF a restaurant downloads for each subscription invoice. */
final class InvoicePdf
{
    public function download(Invoice $invoice, bool $inline = false): Response
    {
        return $this->pdf($invoice)->{$inline ? 'stream' : 'download'}($invoice->number.'.pdf');
    }

    /** The raw PDF bytes (bulk zip download). */
    public function bytes(Invoice $invoice): string
    {
        return $this->pdf($invoice)->output();
    }

    private function pdf(Invoice $invoice): \Barryvdh\DomPDF\PDF
    {
        $invoice->loadMissing(['items', 'payments', 'subscription.plan']);
        $s = app(PlatformSettings::class);
        $seller = ['name' => $s->get('platform.legal_name') ?: ($s->get('branding.name') ?: (string) config('app.name')), 'address' => $s->get('platform.address'), 'tax_id' => $s->get('platform.tax_id'), 'email' => $s->get('platform.support_email')];

        return Pdf::loadView('billing.invoice-pdf', ['invoice' => $invoice, 'seller' => $seller])
            ->setPaper('a4');
    }
}
