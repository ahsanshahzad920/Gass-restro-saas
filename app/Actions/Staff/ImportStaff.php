<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Enums\MembershipStatus;
use App\Enums\TenantRole;
use App\Models\Branch;
use App\Models\DataImport;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use League\Csv\Reader;
use Throwable;

/**
 * Invites staff from a CSV with the columns email, name, role, branches (short names separated by ;).
 * A dry run only checks the file and reports problems per row. A real run invites the valid rows.
 */
final readonly class ImportStaff
{
    public const int MAX_ROWS = 500;

    public function __construct(private InviteStaff $invite) {}

    public function handle(Tenant $tenant, User $by, string $path, string $fileName, bool $dryRun): DataImport
    {
        $rows = $this->read($path);
        $branches = Branch::query()->where('is_active', true)->pluck('id', 'slug')->all();
        $active = Membership::query()->where('status', MembershipStatus::Active)->with('user')->get()->pluck('user.email')->map(fn ($e) => mb_strtolower((string) $e))->all();
        $roles = array_map(fn (TenantRole $role): string => $role->value, TenantRole::invitable());
        $problems = [];
        $valid = [];
        $seen = [];

        foreach ($rows as $number => $row) {
            $email = mb_strtolower(trim((string) ($row['email'] ?? '')));
            $messages = Validator::make($row + ['email' => $email], [
                'email' => ['required', 'email:rfc', 'max:255'],
                'role' => ['required', 'in:'.implode(',', $roles)],
            ], ['role.in' => __('Role must be one of: :roles.', ['roles' => implode(', ', $roles)])])->errors()->all();

            $slugs = array_values(array_filter(array_map('trim', explode(';', (string) ($row['branches'] ?? '')))));
            $unknown = array_diff($slugs, array_keys($branches));

            if ($unknown !== []) {
                $messages[] = __('Unknown branches: :list.', ['list' => implode(', ', $unknown)]);
            }

            if (isset($seen[$email])) {
                $messages[] = __('This email is also on row :row.', ['row' => $seen[$email]]);
            }

            if (in_array($email, $active, true)) {
                $messages[] = __('This person already works here.');
            }

            if ($messages === [] && isset($row['role'])) {
                try {
                    $this->invite->assertMayGrant($by, (string) $row['role']);
                } catch (ValidationException) {
                    $messages[] = __('You cannot give someone this role.');
                }
            }

            $seen[$email] ??= $number;

            if ($messages === []) {
                $valid[$number] = ['email' => $email, 'role' => (string) $row['role'], 'branches' => array_map(fn ($s) => $branches[$s], $slugs)];
            } else {
                $problems[$number] = $messages;
            }
        }

        $imported = 0;

        if (! $dryRun) {
            foreach ($valid as $number => $row) {
                try {
                    $this->invite->handle($tenant, $by, $row['email'], $row['role'], $row['branches'] === [] ? null : $row['branches']);
                    $imported++;
                } catch (Throwable $e) {
                    $problems[$number] = [$e instanceof ValidationException ? implode(' ', $e->validator->errors()->all()) : __('Could not invite.')];
                }
            }
        }

        return DataImport::query()->create([
            'user_id' => $by->id, 'dataset' => 'staff', 'file_name' => mb_substr($fileName, 0, 255), 'dry_run' => $dryRun,
            'total_rows' => count($rows), 'valid_rows' => count($valid), 'imported_rows' => $imported, 'problems' => $problems,
        ]);
    }

    /** @return array<int, array<string, string>> Row number in the file => values by lower-case heading */
    private function read(string $path): array
    {
        try {
            $csv = Reader::createFromPath($path);
            $csv->setHeaderOffset(0);
            $headings = array_map(fn (string $h): string => mb_strtolower(trim($h, " \t\n\r\0\x0B\u{FEFF}")), $csv->getHeader());

            if (! in_array('email', $headings, true) || ! in_array('role', $headings, true)) {
                throw ValidationException::withMessages(['file' => __('The first row must name the columns: email, name, role, branches.')]);
            }

            $rows = [];
            foreach ($csv->getRecords($headings) as $offset => $record) {
                if (count($rows) >= self::MAX_ROWS) {
                    throw ValidationException::withMessages(['file' => __('Import at most :max people at a time.', ['max' => self::MAX_ROWS])]);
                }
                $rows[$offset + 1] = array_map(fn ($v) => (string) $v, $record);
            }

            return $rows;
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => __('This file could not be read as CSV.')]);
        }
    }
}
