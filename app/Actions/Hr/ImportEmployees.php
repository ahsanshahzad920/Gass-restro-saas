<?php

declare(strict_types=1);

namespace App\Actions\Hr;

use App\Models\Branch;
use App\Models\Hr\Department;
use App\Models\Hr\Designation;
use App\Models\Hr\Employee;
use Illuminate\Support\Facades\DB;

/**
 * Imports employees from a CSV (columns: name, email, phone, employment_type, hire_date, branch,
 * department, designation). A dry run validates and counts without writing; a real run creates the
 * valid rows. Returns a summary for the UI.
 *
 * @phpstan-type Summary array{total: int, valid: int, imported: int, errors: list<string>}
 */
final class ImportEmployees
{
    private const TYPES = ['full_time', 'part_time', 'casual', 'contractor'];

    /** @return Summary */
    public function handle(string $path, bool $dryRun): array
    {
        $rows = $this->rows($path);
        $branches = Branch::query()->pluck('id', 'name');
        $errors = [];
        $valid = [];

        foreach ($rows as $i => $row) {
            $line = $i + 2; // +1 header, +1 to 1-index
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                $errors[] = __('Row :n: a name is required.', ['n' => $line]);

                continue;
            }

            $branchId = $row['branch'] ?? null ? $branches->get(trim((string) $row['branch'])) : Branch::query()->where('is_default', true)->value('id');
            if ($branchId === null) {
                $errors[] = __('Row :n: unknown branch ":b".', ['n' => $line, 'b' => $row['branch'] ?? '']);

                continue;
            }

            $type = in_array($row['employment_type'] ?? '', self::TYPES, true) ? $row['employment_type'] : 'full_time';
            $valid[] = [
                'branch_id' => $branchId, 'name' => $name, 'email' => trim((string) ($row['email'] ?? '')) ?: null,
                'phone' => trim((string) ($row['phone'] ?? '')) ?: null, 'employment_type' => $type,
                'hire_date' => $this->date($row['hire_date'] ?? null),
                'department_id' => $this->lookup(Department::class, $branchId, $row['department'] ?? null),
                'designation_id' => $this->lookup(Designation::class, $branchId, $row['designation'] ?? null),
            ];
        }

        $imported = 0;
        if (! $dryRun && $valid !== []) {
            DB::transaction(function () use ($valid, &$imported): void {
                foreach ($valid as $attrs) {
                    Employee::query()->create(['code' => Employee::nextCode(), ...$attrs]);
                    $imported++;
                }
            });
        }

        return ['total' => count($rows), 'valid' => count($valid), 'imported' => $imported, 'errors' => $errors];
    }

    /** @return list<array<string, string>> */
    private function rows(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        $header = null;
        $rows = [];
        while (($line = fgetcsv($handle)) !== false) {
            if ($header === null) {
                $header = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $line);

                continue;
            }
            $rows[] = array_combine($header, array_pad(array_slice($line, 0, count($header)), count($header), ''));
        }
        fclose($handle);

        return $rows;
    }

    private function lookup(string $model, int $branchId, ?string $name): ?int
    {
        $name = trim((string) $name);

        return $name === '' ? null : $model::query()->where('branch_id', $branchId)->where('name', $name)->value('id');
    }

    private function date(?string $value): ?string
    {
        $value = trim((string) $value);

        try {
            return $value === '' ? null : \Carbon\CarbonImmutable::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
