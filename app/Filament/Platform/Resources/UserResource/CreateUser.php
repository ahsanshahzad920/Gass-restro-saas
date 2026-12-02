<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\UserResource;

use App\Filament\Platform\Resources\UserResource;
use App\Models\User;
use App\Support\Platform\AccessManager;
use App\Support\Platform\PlatformInvites;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Invite: the person gets a signed link (valid for the configured hours) to set a password, then sets up two-factor. */
class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $manager = app(AccessManager::class);
        $user = User::query()->where('email', $data['email'])->first()
            ?? User::query()->create(['name' => $data['name'], 'email' => $data['email'], 'password' => Str::password(40)]);

        $manager->setUserRoles($user, (array) ($data['roles'] ?? []), auth()->user());
        $manager->setOverrides($user, (array) ($data['overrides'] ?? []), auth()->user());
        app(PlatformInvites::class)->send($user, auth()->user());
        $manager->log(auth()->user(), $user, 'user.invited', 'Invited '.$user->email, ['roles' => $data['roles'] ?? []]);

        return $user;
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return __('Invitation sent.');
    }
}
