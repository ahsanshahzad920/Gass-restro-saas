<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\RoleResource;

use App\Filament\Platform\Resources\RoleResource;
use App\Models\User;
use App\Support\Platform\AccessManager;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/** Saving shows a diff first: "+5 enabled, −2 disabled, affects 3 users". */
class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $role = $this->getRecord();
        abort_if($role instanceof Role && RoleResource::isSuper($role), 403, __('The Super admin role cannot be edited.'));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->submit(null)->requiresConfirmation()
            ->modalHeading(__('Save role changes?'))
            ->modalDescription(function (): string {
                /** @var Role $role */
                $role = $this->getRecord();
                $before = app(AccessManager::class)->roleKeys($role);
                $after = (array) ($this->data['permission_keys'] ?? []);
                $users = DB::table('model_has_roles')->where('role_id', $role->id)->where('tenant_id', User::PLATFORM_TEAM)->count();

                return __('+:added enabled, −:removed disabled, affects :users users.', ['added' => count(array_diff($after, $before)), 'removed' => count(array_diff($before, $after)), 'users' => $users]);
            })
            ->action(fn () => $this->save());
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Role $record */
        $manager = app(AccessManager::class);
        if (! $record->getAttribute('is_system') && isset($data['name'])) {
            $record->name = $data['name'];
        }
        $record->setAttribute('description', $data['description'] ?? null);
        if ($record->isDirty()) {
            $manager->log(auth()->user(), $record, 'role.updated', 'Updated role '.$record->name, ['changes' => $record->getDirty()]);
            $record->save();
        }
        $manager->syncRolePermissions($record, (array) ($data['permission_keys'] ?? []), auth()->user());

        return $record;
    }
}
