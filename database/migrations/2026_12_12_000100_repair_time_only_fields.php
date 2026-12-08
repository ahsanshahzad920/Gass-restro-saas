<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Repair: from 2026-12-07 21:28 UTC until the TimePicker fix, back-office forms converted time-only
 * fields (branch "Business day ends at", menu opening hours) from the restaurant's timezone to UTC
 * on save. Rows saved in that window are turned back into the restaurant's wall-clock time.
 */
return new class extends Migration
{
    private const string FROM = '2026-12-07 21:28:57';

    public function up(): void
    {
        foreach (DB::table('tenants')->get(['id', 'timezone']) as $tenant) {
            $branchZone = DB::table('branches')->where('tenant_id', $tenant->id)->orderByDesc('is_default')->whereNotNull('timezone')->value('timezone');
            $zone = (string) ($branchZone ?: ($tenant->timezone ?? null) ?: 'UTC');
            if ($zone === 'UTC') {
                continue;
            }
            $back = fn (?string $time, string $at): ?string => $time === null ? null
                : CarbonImmutable::parse(substr($at, 0, 10).' '.$time, 'UTC')->setTimezone($zone)->format('H:i:s');

            foreach (DB::table('branches')->where('tenant_id', $tenant->id)->where('updated_at', '>=', self::FROM)->get(['id', 'business_day_cutoff', 'updated_at']) as $row) {
                DB::table('branches')->where('id', $row->id)->update(['business_day_cutoff' => $back($row->business_day_cutoff, (string) $row->updated_at)]);
            }
            foreach (DB::table('menu_hours')->where('tenant_id', $tenant->id)->where('updated_at', '>=', self::FROM)->get(['id', 'starts_at', 'ends_at', 'updated_at']) as $row) {
                DB::table('menu_hours')->where('id', $row->id)->update(['starts_at' => $back($row->starts_at, (string) $row->updated_at), 'ends_at' => $back($row->ends_at, (string) $row->updated_at)]);
            }
        }
    }

    public function down(): void
    {
        // Data repair only.
    }
};
