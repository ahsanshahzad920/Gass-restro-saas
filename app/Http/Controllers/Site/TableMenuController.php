<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Models\DiningTable;
use Illuminate\Http\RedirectResponse;

/** A table QR code lands here, then on the online order page for that table. Unknown or retired codes give 404. */
final class TableMenuController
{
    public function __invoke(string $token): RedirectResponse
    {
        $table = DiningTable::query()->where('qr_token', $token)->where('is_active', true)->firstOrFail();

        session(['table_token' => $table->qr_token]);

        // Printed QR codes keep this short link; /menu shows the default online menu by itself.
        return redirect()->route('tenant.site.menu', ['table' => $table->qr_token]);
    }
}
