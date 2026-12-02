<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\UserResource;

use App\Filament\Platform\Resources\UserResource;
use App\Models\User;
use App\Support\Platform\PermissionRegistry;
use App\Support\Platform\PlatformAccess;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // "Can this person do X, and why?"
            Action::make('check')->label(__('Permission check'))->icon('lucide-search-check')->color('gray')
                ->schema([
                    Select::make('user')->label(__('User'))->required()->searchable()
                        ->options(fn (): array => UserResource::getEloquentQuery()->orderBy('name')->get()->mapWithKeys(fn (User $u): array => [$u->id => $u->name.' · '.$u->email])->all()),
                    Select::make('permission')->label(__('Permission'))->required()->searchable()
                        ->options(fn (): array => collect(app(PermissionRegistry::class)->keys())->mapWithKeys(fn (string $k): array => [$k => app(PermissionRegistry::class)->label($k).' ('.$k.')'])->all()),
                ])
                ->action(function (array $data): void {
                    $user = User::query()->findOrFail($data['user']);
                    $r = app(PlatformAccess::class)->explain($user, $data['permission']);
                    Notification::make()->title(($r['allowed'] ? __('Yes') : __('No')).': '.$user->name.' · '.app(PermissionRegistry::class)->label($data['permission']))
                        ->body($r['reason'])->{$r['allowed'] ? 'success' : 'danger'}()->persistent()->send();
                }),
            CreateAction::make()->label(__('Invite user')),
        ];
    }
}
