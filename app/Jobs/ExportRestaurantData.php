<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\DataExport;
use App\Notifications\ExportReady;
use App\Support\Database\TenantTables;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Csv\Writer;
use Throwable;
use ZipArchive;

/**
 * The owner's copy of everything their restaurant stores: one CSV per table in a zip.
 * Secrets (PIN hashes, encrypted settings, tokens) are left out. The link lasts 24 hours.
 * Reviewed for raw access in docs/TENANCY.md: every query filters on this export's tenant_id.
 */
final class ExportRestaurantData implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    private const array SECRET_COLUMNS = ['pos_pin', 'password', 'token_hash', 'config', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'];

    public function __construct(public int $exportId) {}

    public function handle(TenantTables $tables): void
    {
        $export = DataExport::query()->with('user')->findOrFail($this->exportId);
        $export->forceFill(['status' => 'running'])->save();
        $tenantId = $export->tenant_id;

        $path = "exports/{$tenantId}/{$export->ulid}.zip";
        Storage::disk('local')->makeDirectory(dirname($path));
        $zip = new ZipArchive;
        $zip->open(Storage::disk('local')->path($path), ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $rows = 0;

        try {
            foreach ($tables->all() as $table) {
                if (in_array($table, ['data_exports', 'sessions'], true)) {
                    continue;
                }

                $csv = Writer::createFromString();
                $headerWritten = false;

                foreach (DB::table($table)->where('tenant_id', $tenantId)->orderBy(DB::raw('1'))->lazy(1000) as $row) {
                    $values = array_diff_key((array) $row, array_flip(self::SECRET_COLUMNS));

                    if (! $headerWritten) {
                        $csv->insertOne(array_keys($values));
                        $headerWritten = true;
                    }

                    $csv->insertOne(array_map(fn ($v) => RunDataExport::safe(is_scalar($v) || $v === null ? $v : json_encode($v)), $values));
                    $rows++;
                }

                if ($headerWritten) {
                    $zip->addFromString("{$table}.csv", $csv->toString());
                }
            }

            $zip->close();
            $export->forceFill(['status' => 'done', 'path' => $path, 'sha256' => hash_file('sha256', Storage::disk('local')->path($path)) ?: null, 'rows' => $rows, 'completed_at' => now(), 'expires_at' => now()->addDay()])->save();
            $export->user?->notify(new ExportReady($export, mail: true));
        } catch (Throwable $e) {
            $export->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)])->save();

            throw $e;
        }
    }
}
