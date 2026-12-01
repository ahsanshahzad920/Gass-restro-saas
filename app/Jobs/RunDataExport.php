<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\DataExport;
use App\Notifications\ExportReady;
use App\Support\DataTransfer\Datasets;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Throwable;

/** Writes one table to CSV or XLSX on the private disk, then tells the person it is ready. */
final class RunDataExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $exportId) {}

    public function handle(): void
    {
        $export = DataExport::query()->with('user')->findOrFail($this->exportId);
        $export->forceFill(['status' => 'running'])->save();
        $dataset = Datasets::get($export->dataset);

        $path = "exports/{$export->tenant_id}/{$export->ulid}.{$export->format}";
        Storage::disk('local')->makeDirectory(dirname($path));
        $writer = $export->format === 'xlsx' ? new XlsxWriter : new CsvWriter;

        try {
            $writer->openToFile(Storage::disk('local')->path($path));
            $writer->addRow(Row::fromValues(array_keys($dataset->columns())));
            $rows = 0;

            foreach ($dataset->query()->lazy(500) as $record) {
                $writer->addRow(Row::fromValues(array_values(array_map(fn (callable $value) => self::safe($value($record)), $dataset->columns()))));
                $rows++;
            }

            $writer->close();
            $export->forceFill(['status' => 'done', 'path' => $path, 'sha256' => hash_file('sha256', Storage::disk('local')->path($path)) ?: null, 'rows' => $rows, 'completed_at' => now(), 'expires_at' => now()->addDay()])->save();
            $export->user?->notify(new ExportReady($export));
        } catch (Throwable $e) {
            $export->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)])->save();

            throw $e;
        }
    }

    /** Stops spreadsheet formulas from running when someone opens the file. */
    public static function safe(string|int|float|bool|null $value): string|int|float|bool|null
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
