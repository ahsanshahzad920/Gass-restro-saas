<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Backups\PlatformBackups;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Proves a backup can be restored: loads it into a throwaway database, compares the tables and row
 * counts with the live database, then drops the throwaway one. The live database is never touched.
 */
class VerifyBackup extends Command
{
    protected $signature = 'backups:verify {file : Backup zip, absolute or relative to the backup disk}';

    protected $description = 'Restore a backup into a temporary database, check table counts, then drop it';

    public function handle(PlatformBackups $backups): int
    {
        $file = (string) $this->argument('file');
        $disk = (string) (config('backup.backup.destination.disks')[0] ?? 'local');
        $path = is_file($file) ? $file : Storage::disk($disk)->path($file);

        if (! is_file($path)) {
            $this->error("Backup not found: {$file}");

            return self::FAILURE;
        }

        $live = (string) DB::getDatabaseName();
        // The app user may create databases named like its test databases only.
        $temp = $live.'_test_verify_'.Str::lower(Str::random(6));
        DB::statement("CREATE DATABASE `{$temp}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        try {
            $backups->import($path, $temp);
            $rows = [];
            $problems = 0;
            foreach ($this->tables($live) as $table) {
                $restored = $this->tables($temp)->contains($table) ? (int) DB::table("{$temp}.{$table}")->count() : null;
                $current = (int) DB::table("{$live}.{$table}")->count();
                $rows[] = [$table, $current, $restored ?? 'missing'];
                $problems += $restored === null ? 1 : 0;
            }
            $this->table(['Table', 'Live rows', 'Restored rows'], $rows);
            $this->line(sprintf('%d tables checked, %d missing, %s rows restored.', count($rows), $problems, number_format(array_sum(array_map(fn (array $r): int => (int) $r[2], $rows)))));

            if ($problems > 0) {
                $this->error('The backup is missing tables.');

                return self::FAILURE;
            }
            $this->info('Backup verified: it restores cleanly.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Verify failed: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            DB::statement("DROP DATABASE IF EXISTS `{$temp}`");
        }
    }

    /** @return Collection<int, string> */
    private function tables(string $database): Collection
    {
        return collect(DB::select('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = ? AND table_type = ?', [$database, 'BASE TABLE']))
            ->map(fn (object $row): string => (string) $row->t)->sort()->values();
    }
}
