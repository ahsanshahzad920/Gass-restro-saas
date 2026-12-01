<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Enums\MembershipStatus;
use App\Enums\TenantRole;
use App\Enums\TenantStatus;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\User;
use App\Support\Modules\ModulePermissions;
use App\Support\Money\CurrencyStyle;
use Illuminate\Support\Facades\DB;

final class CreateTenant
{
    public function __construct(private readonly ModulePermissions $permissions) {}

    public function handle(User $owner, string $name, string $slug): Tenant
    {
        // A new restaurant must never miss a permission added by a deploy that skipped the sync.
        $this->permissions->sync();

        return DB::transaction(function () use ($owner, $name, $slug): Tenant {
            $tenant = (new Tenant)->forceFill([
                'name' => $name,
                'slug' => $slug,
                'owner_id' => $owner->id,
                'status' => TenantStatus::Pending,
                'currency_code' => CurrencyStyle::forCountry(null),
                'locale' => $owner->locale,
                'timezone' => $owner->timezone,
            ]);
            $tenant->save();

            $tenant->run(function () use ($owner, $name): void {
                (new Branch)->forceFill(['name' => $name, 'slug' => 'main', 'is_default' => true])->save();
                TenantSite::query()->create([]);
                (new Membership)->forceFill(['user_id' => $owner->id, 'status' => MembershipStatus::Active])->save();
                $owner->unsetRelation('roles')->assignRole(TenantRole::Owner->value);
            });

            // Roles were loaded for the new restaurant. They must not linger in another context.
            $owner->unsetRelation('roles');

            return $tenant;
        });
    }
}
