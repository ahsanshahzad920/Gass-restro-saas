<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Enums\MembershipStatus;
use App\Models\DataExport;
use App\Models\Membership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Signed, expiring downloads. The link alone is not enough: the person must be signed in,
 * be the one who asked, and still work at that restaurant.
 */
final class ExportDownloadController
{
    public function __invoke(Request $request, string $export): StreamedResponse
    {
        $record = DataExport::withoutTenancy()->where('ulid', $export)->firstOrFail();
        $user = $request->user();

        abort_unless($user !== null && $record->user_id === $user->id, 404);
        abort_unless(Membership::withoutTenancy()->where('tenant_id', $record->tenant_id)->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active)->exists(), 404);
        abort_unless($record->isDownloadable() && $record->path !== null && Storage::disk('local')->exists($record->path), 410);

        $name = str($record->dataset)->append('-', $record->created_at->format('Y-m-d'), '.', pathinfo($record->path, PATHINFO_EXTENSION));

        return Storage::disk('local')->download($record->path, (string) $name);
    }
}
