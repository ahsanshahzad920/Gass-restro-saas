<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\PlatformBackup;
use App\Support\Backups\PlatformBackups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/** Platform database backups. Only the super admin reaches these routes (can:platform.admin, two-factor). */
final class BackupController
{
    public function index(PlatformBackups $backups): View
    {
        $backups->sync();

        return view('admin.backups', ['backups' => PlatformBackup::query()->with('restoredBy')->latest()->paginate(25)]);
    }

    public function store(PlatformBackups $backups): RedirectResponse
    {
        $made = $backups->make('manual');

        return back()->with('notice', $made !== null ? __('Backup made.') : __('The backup could not be made. Check the backup settings.'));
    }

    public function restore(Request $request, PlatformBackup $backup, PlatformBackups $backups): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password:web'], 'confirm' => ['required', 'in:RESTORE']]);

        try {
            $backups->restore($backup, $request->user());
        } catch (Throwable $e) {
            return back()->with('notice', $e->getMessage());
        }

        return back()->with('notice', __('Database restored. A safety backup was made first.'));
    }
}
