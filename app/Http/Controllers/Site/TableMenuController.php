<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Models\DiningTable;
use App\Models\OnlineMenu;
use Illuminate\Http\RedirectResponse;

/** A table QR code lands here, then on the online order page for that table. Unknown or retired codes give 404. */
final class TableMenuController
{
    public function __invoke(string $token): RedirectResponse
    {
        $table = DiningTable::query()->where('qr_token', $token)->where('is_active', true)->firstOrFail();

        session(['table_token' => $table->qr_token]);

        $default = OnlineMenu::query()->where('is_default', true)->where('is_active', true)->first();

        return $default !== null
            ? redirect()->route('tenant.online-menu', ['slug' => $default->slug, 'table' => $table->qr_token])
            : redirect()->route('tenant.order', ['table' => $table->qr_token]);
    }
}
