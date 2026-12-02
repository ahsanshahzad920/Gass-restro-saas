<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Billing\InvoicePdf;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** A subscription invoice as PDF. Reached by signed links (emails, Billing page, Platform admin). */
final class InvoiceController extends Controller
{
    public function __invoke(Request $request, string $invoice, InvoicePdf $pdf): Response
    {
        $model = Invoice::withoutTenancy()->where('ulid', $invoice)->firstOrFail();

        return $model->tenant->run(fn (): Response => $pdf->download($model, $request->boolean('inline')));
    }
}
