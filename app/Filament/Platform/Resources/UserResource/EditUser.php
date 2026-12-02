<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\UserResource;

use App\Actions\Security\ResetTwoFactor;
use App\Filament\Platform\Resources\UserResource;
use App\Models\AuthLog;
use App\Models\User;
use App\Notifications\PlatformAccountNotice;
use App\Support\Platform\AccessManager;
use App\Support\Platform\PlatformInvites;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    private function user(): User
    {
        /** @var User */
        return $this->getRecord();
    }

    private function can(string $permission): bool
    {
        return auth()->user()?->canPlatform($permission) ?? false;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $record */
        $manager = app(AccessManager::class);
        $emailChanged = $record->email !== $data['email'];
        $record->fill(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'timezone' => $data['timezone'] ?? $record->timezone, 'locale' => $data['locale'] ?? $record->locale]);
        if ($emailChanged) {
            $record->forceFill(['email_verified_at' => null]);
        }
        if ($record->isDirty()) {
            $manager->log(auth()->user(), $record, 'user.updated', 'Updated profile of '.$record->email, ['changes' => array_keys($record->getDirty())]);
            $record->save();
        }
        if ($emailChanged) {
            $record->sendEmailVerificationNotification();
        }

        $manager->setUserRoles($record, array_values((array) ($data['roles'] ?? [])), auth()->user());
        $manager->setOverrides($record, (array) ($data['overrides'] ?? []), auth()->user());

        return $record;
    }

    /** @return Collection<int, \stdClass> Open sessions (database session driver). */
    public function sessions(): Collection
    {
        return DB::table('sessions')->where('user_id', $this->user()->id)->orderByDesc('last_activity')->get(['id', 'ip_address', 'user_agent', 'last_activity']);
    }

    /** @return Collection<int, AuthLog> */
    public function logins(): Collection
    {
        return AuthLog::query()->where('user_id', $this->user()->id)->latest('created_at')->limit(50)->get();
    }

    public function revokeSession(string $id): void
    {
        abort_unless($this->can('users.manage'), 403);
        DB::table('sessions')->where('id', $id)->where('user_id', $this->user()->id)->delete();
        app(AccessManager::class)->log(auth()->user(), $this->user(), 'user.session_revoked', 'Revoked a session of '.$this->user()->email);
        Notification::make()->title(__('Session ended.'))->success()->send();
    }

    protected function getHeaderActions(): array
    {
        $user = fn (): User => $this->user();
        $manager = fn (): AccessManager => app(AccessManager::class);

        return [
            ActionGroup::make([
                Action::make('reset2fa')->label(__('Reset two-factor'))->icon('lucide-key-round')->color('danger')
                    ->authorize(fn (): bool => $this->can('users.reset_2fa'))->visible(fn (): bool => $user()->id !== auth()->id())
                    ->schema([TextInput::make('reason')->label(__('Reason (logged)'))->required()->maxLength(255)])
                    ->action(function (array $data) use ($user): void {
                        app(ResetTwoFactor::class)->handle($user(), $data['reason'], auth()->user(), 'platform');
                        $user()->notify(new PlatformAccountNotice('two_factor_reset'));
                        Notification::make()->title(__('Two-factor reset. They set it up again at next sign-in.'))->success()->send();
                    }),
                Action::make('forcePassword')->label(__('Force password reset'))->icon('lucide-lock-keyhole')
                    ->authorize(fn (): bool => $this->can('users.manage'))->requiresConfirmation()
                    ->action(function () use ($user, $manager): void {
                        $user()->forceFill(['must_change_password' => true])->save();
                        Password::broker()->sendResetLink(['email' => $user()->email]);
                        $manager()->log(auth()->user(), $user(), 'user.password_reset_forced', 'Forced a password reset for '.$user()->email);
                        Notification::make()->title(__('They must choose a new password. A reset link was emailed.'))->success()->send();
                    }),
                Action::make('signOutAll')->label(__('Sign out all sessions'))->icon('lucide-log-out')
                    ->authorize(fn (): bool => $this->can('users.manage'))->requiresConfirmation()
                    ->action(function () use ($user, $manager): void {
                        $manager()->killSessions($user());
                        $manager()->log(auth()->user(), $user(), 'user.sessions_ended', 'Signed '.$user()->email.' out everywhere');
                        Notification::make()->title(__('Signed out everywhere.'))->success()->send();
                    }),
                Action::make('unlock')->label(__('Unlock'))->icon('lucide-lock-open')
                    ->authorize(fn (): bool => $this->can('users.manage'))->visible(fn (): bool => $user()->locked_until?->isFuture() === true)
                    ->action(function () use ($user, $manager): void {
                        $user()->forceFill(['locked_until' => null])->save();
                        $manager()->log(auth()->user(), $user(), 'user.unlocked', 'Unlocked '.$user()->email);
                        Notification::make()->title(__('Unlocked.'))->success()->send();
                    }),
                Action::make('resendInvite')->label(__('Resend invite'))->icon('lucide-send')
                    ->authorize(fn (): bool => $this->can('users.manage'))->visible(fn (): bool => $user()->invite_accepted_at === null)
                    ->action(function () use ($user, $manager): void {
                        app(PlatformInvites::class)->send($user(), auth()->user());
                        $manager()->log(auth()->user(), $user(), 'user.invited', 'Resent invite to '.$user()->email);
                        Notification::make()->title(__('Invitation sent again.'))->success()->send();
                    }),
                Action::make('revokeInvite')->label(__('Revoke invite'))->icon('lucide-ban')->color('danger')
                    ->authorize(fn (): bool => $this->can('users.manage'))->visible(fn (): bool => $user()->invite_token !== null && $user()->invite_accepted_at === null)
                    ->requiresConfirmation()
                    ->action(function () use ($user, $manager): void {
                        app(PlatformInvites::class)->revoke($user());
                        $manager()->log(auth()->user(), $user(), 'user.invite_revoked', 'Revoked the invite of '.$user()->email);
                        Notification::make()->title(__('Invite revoked. The link no longer works.'))->success()->send();
                    }),
            ])->label(__('Security'))->button()->icon('lucide-shield'),
        ];
    }
}
