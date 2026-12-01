<?php

declare(strict_types=1);

namespace App\Support\Backups;

use App\Models\PlatformBackup;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Platform database backups: record each file with a sha256, make one on demand, and restore.
 * Restore is for the platform super admin only, because one database holds every restaurant.
 * A safety backup is always made first, and a file whose hash no longer matches is refused.
 */
final class PlatformBackups
{
    /** Records backup files that are not in the table yet. */
    public function sync(): int
    {
        $added = 0;
        foreach ((array) config('backup.backup.destination.disks', []) as $disk) {
            foreach (Storage::disk($disk)->allFiles((string) config('backup.backup.name')) as $path) {
                if (str_ends_with($path, '.zip') && ! PlatformBackup::query()->where('path', $path)->exists()) {
                    PlatformBackup::query()->create(['disk' => $disk, 'path' => $path, 'size' => Storage::disk($disk)->size($path), 'sha256' => hash_file('sha256', Storage::disk($disk)->path($path)) ?: '', 'kind' => 'scheduled']);
                    $added++;
                }
            }
        }

        return $added;
    }

    public function make(string $kind = 'manual'): ?PlatformBackup
    {
        $before = PlatformBackup::query()->max('id');
        Artisan::call('backup:run', ['--only-db' => true, '--disable-notifications' => true]);
        $this->sync();
        $latest = PlatformBackup::query()->where('id', '>', (int) $before)->latest('id')->first();
        $latest?->forceFill(['kind' => $kind])->save();

        return $latest;
    }

    public function verify(PlatformBackup $backup): bool
    {
        $disk = Storage::disk($backup->disk);

        return $disk->exists($backup->path) && hash_equals($backup->sha256, (string) hash_file('sha256', $disk->path($backup->path)));
    }

    public function restore(PlatformBackup $backup, User $by): void
    {
        if (! $by->isSuperAdmin()) {
            throw new RuntimeException('Only the platform super admin can restore the database.');
        }

        if (! $this->verify($backup)) {
            throw new RuntimeException('The backup file is missing or its integrity hash does not match.');
        }

        $this->make('safety') ?? throw new RuntimeException('The safety backup could not be made, so nothing was restored.');

        $this->import(Storage::disk($backup->disk)->path($backup->path), (string) config('database.connections.'.config('database.default').'.database'));

        $backup->forceFill(['restored_at' => now(), 'restored_by_id' => $by->id])->save();
        activity('platform')->causedBy($by)->performedOn($backup)->event('database.restored')->withProperties(['path' => $backup->path])->log('Database restored');
    }

    /** Loads the SQL dump inside a backup zip into the given database on the default connection. */
    public function import(string $zipPath, string $database): void
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('The backup file could not be opened.');
        }
        $sql = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_ends_with((string) $zip->getNameIndex($i), '.sql')) {
                $sql = (string) $zip->getFromIndex($i);
                break;
            }
        }
        $zip->close();

        if ($sql === null) {
            throw new RuntimeException('The backup has no database dump.');
        }

        $db = config('database.connections.'.config('database.default'));
        $binary = rtrim((string) ($db['dump']['dump_binary_path'] ?? ''), '/\\');
        $result = Process::timeout(3600)->env(['MYSQL_PWD' => (string) ($db['password'] ?? '')])->input($sql)
            ->run([($binary !== '' ? $binary.DIRECTORY_SEPARATOR : '').'mysql', '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'], $database]);

        if ($result->failed()) {
            throw new RuntimeException('The import failed: '.mb_substr($result->errorOutput(), 0, 200));
        }
    }
}
