<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\AdminUserResource;

use App\Filament\Platform\ManagePage;
use App\Filament\Platform\Resources\AdminUserResource;
use App\Models\User;
use Filament\Actions\CreateAction;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class ManageAdminUsers extends ManagePage
{
    protected static string $resource = AdminUserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Invite platform user'))
                ->using(function (array $data): User {
                    $user = User::query()->where('email', $data['email'])->first() ?? new User(['name' => $data['name'], 'email' => $data['email'], 'password' => Str::password(32)]);
                    $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now(), 'must_enrol_two_factor' => true])->save();
                    $user->setPlatformRole($data['platform_role']);
                    Password::broker()->sendResetLink(['email' => $user->email]);
                    activity('platform')->causedBy(auth()->user())->performedOn($user)->event('admin.invited')->withProperties(['role' => $data['platform_role']])->log('Invited a platform user');

                    return $user;
                })
                ->successNotificationTitle(__('Invited. They get an email to set a password.')),
        ];
    }
}
