<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Hard-deletes a restaurant and everything it owns: every row with its tenant_id (found from the schema,
 * so new tables are covered), its media folder, and owner/staff accounts that belong to nothing else.
 * Used for test restaurants and for restaurants deleted more than 30 days ago. Cannot be undone.
 */
final class PurgeTenant
{
    public function handle(Tenant $tenant): void
    {
        $id = $tenant->id;
        $userIds = DB::table('memberships')->where('tenant_id', $id)->pluck('user_id')->push($tenant->owner_id)->unique()->filter()->values()->all();
        $tables = DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())->where('column_name', 'tenant_id')
            ->where('table_name', '!=', 'tenants')->selectRaw('TABLE_NAME as t')->pluck('t')->all();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            DB::transaction(function () use ($tables, $id, $userIds): void {
                foreach ($tables as $table) {
                    DB::table((string) $table)->where('tenant_id', $id)->delete();
                }
                DB::table('tenants')->where('id', $id)->delete();

                foreach ($userIds as $userId) {
                    $other = DB::table('memberships')->where('user_id', $userId)->exists()
                        || DB::table('tenants')->where('owner_id', $userId)->exists()
                        || DB::table('model_has_roles')->where('model_id', $userId)->where('model_type', (new User)->getMorphClass())->where('tenant_id', User::PLATFORM_TEAM)->exists();
                    if (! $other) {
                        DB::table('sessions')->where('user_id', $userId)->delete();
                        DB::table('users')->where('id', $userId)->delete();
                    }
                }
            });
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        Storage::disk('public')->deleteDirectory('tenants/'.$id);
        activity('platform')->causedBy(auth()->user())->event('tenant.purged')->withProperties(['tenant_id' => $id, 'slug' => $tenant->slug, 'name' => $tenant->name])->log('Permanently deleted restaurant '.$tenant->name);
    }
}
