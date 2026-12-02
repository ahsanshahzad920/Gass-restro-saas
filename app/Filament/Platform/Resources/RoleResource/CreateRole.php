<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\RoleResource;

use App\Filament\Platform\Resources\RoleResource;
use App\Models\User;
use App\Support\Platform\AccessManager;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $role = Role::query()->create(['name' => $data['name'], 'guard_name' => 'web', 'tenant_id' => User::PLATFORM_TEAM, 'description' => $data['description'] ?? null]);
        $manager = app(AccessManager::class);
        $manager->log(auth()->user(), $role, 'role.created', 'Created role '.$role->name);
        $manager->syncRolePermissions($role, (array) ($data['permission_keys'] ?? []), auth()->user());

        return $role;
    }
}
