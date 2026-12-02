<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\PlatformResource;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Platform staff and their role (Super admin, Finance, Support). New staff get a password-reset link
 * and must set up two-factor authentication before the panel opens.
 */
class AdminUserResource extends PlatformResource
{
    protected static ?string $model = User::class;

    protected static string $area = 'admins';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-user-cog';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'admins';

    public static function getModelLabel(): string
    {
        return __('platform user');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Admins & roles');
    }

    /** @return Builder<User> */
    public static function getEloquentQuery(): Builder
    {
        return User::query()->whereHas('platformRoles', fn (Builder $r) => $r->whereIn('roles.name', array_keys(User::PLATFORM_ROLES)));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(120),
            TextInput::make('email')->label(__('Email'))->email()->required()->maxLength(190)->unique(ignoreRecord: true)->disabledOn('edit'),
            Select::make('platform_role')->label(__('Role'))->required()->options(array_map('__', User::PLATFORM_ROLES))
                ->afterStateHydrated(fn (Select $component, ?User $record) => $component->state($record?->platformRole()))
                ->helperText(__('Finance: plans, subscriptions, payments, coupons and reports. Support: restaurants, landing page and announcements.')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->description(fn (User $record): string => $record->email),
                TextColumn::make('role')->label(__('Role'))->badge()->state(fn (User $record): string => __(User::PLATFORM_ROLES[$record->platformRole() ?? ''] ?? '—')),
                IconColumn::make('two_factor_confirmed_at')->label(__('Two-factor'))->boolean()->state(fn (User $record): bool => $record->two_factor_confirmed_at !== null),
                TextColumn::make('last_login_at')->label(__('Last sign-in'))->since()->placeholder(__('Never')),
                IconColumn::make('deactivated_at')->label(__('Active'))->boolean()->state(fn (User $record): bool => $record->deactivated_at === null),
            ])
            ->recordActions([
                EditAction::make()->using(function (User $record, array $data): User {
                    if ($record->id === auth()->id() && $data['platform_role'] !== User::SUPER_ADMIN) {
                        Notification::make()->title(__('You cannot remove your own super admin role.'))->danger()->send();

                        return $record;
                    }
                    $record->update(['name' => $data['name']]);
                    $record->setPlatformRole($data['platform_role']);

                    return $record;
                }),
                Action::make('deactivate')->label(__('Deactivate'))->icon('lucide-user-x')->color('danger')
                    ->visible(fn (User $record): bool => $record->deactivated_at === null && $record->id !== auth()->id())
                    ->requiresConfirmation()
                    ->action(function (User $record): void {
                        $record->forceFill(['deactivated_at' => now(), 'session_version' => $record->session_version + 1])->save();
                        Notification::make()->title(__('Deactivated and signed out.'))->success()->send();
                    }),
                Action::make('reactivate')->label(__('Reactivate'))->icon('lucide-user-check')
                    ->visible(fn (User $record): bool => $record->deactivated_at !== null)
                    ->action(fn (User $record) => $record->forceFill(['deactivated_at' => null])->save()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => AdminUserResource\ManageAdminUsers::route('/')];
    }
}
