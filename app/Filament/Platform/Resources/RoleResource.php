<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\PlatformResource;
use App\Models\User;
use App\Support\Platform\AccessManager;
use App\Support\Platform\PermissionRegistry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Unique;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use UnitEnum;

/** Platform roles (spatie roles on team 0) and their permission matrix. */
class RoleResource extends PlatformResource
{
    protected static ?string $model = Role::class;

    protected static string $permissionModule = 'roles';

    protected static array $permissionAbilities = ['view_any', 'view'];

    protected static array $abilityMap = ['create' => 'roles.manage', 'update' => 'roles.manage', 'delete' => 'roles.manage'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-shield';

    protected static string|UnitEnum|null $navigationGroup = 'Users & Access';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'roles';

    public static function getModelLabel(): string
    {
        return __('role');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Roles');
    }

    /** @return Builder<Role> */
    public static function getEloquentQuery(): Builder
    {
        return Role::query()->where('tenant_id', User::PLATFORM_TEAM)
            ->withCount(['permissions as permissions_count' => fn (Builder $q) => $q->where('name', 'like', PermissionRegistry::PREFIX.'%')->whereNull('orphaned_at')])
            ->addSelect(['users_count' => DB::table('model_has_roles')->selectRaw('count(*)')->whereColumn('model_has_roles.role_id', 'roles.id')->where('model_has_roles.tenant_id', User::PLATFORM_TEAM)]);
    }

    public static function isSuper(?Role $role): bool
    {
        return $role !== null && app(AccessManager::class)->isSuperRole($role);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label(__('Name'))->required()->maxLength(60)->alphaDash()
                    ->disabled(fn (?Role $record): bool => self::isSuper($record) || (bool) $record?->getAttribute('is_system'))
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('tenant_id', User::PLATFORM_TEAM)->where('guard_name', 'web'))
                    ->helperText(__('Lower case, e.g. "billing-clerk". System roles keep their name.')),
                TextInput::make('description')->label(__('Description'))->maxLength(255)->disabled(fn (?Role $record): bool => self::isSuper($record)),
            ]),
            Section::make(__('Permissions'))->columnSpanFull()->schema([
                ViewField::make('permission_keys')->hiddenLabel()->view('filament.platform.permission-matrix')
                    ->viewData(fn (?Role $record): array => ['mode' => 'role', 'locked' => self::isSuper($record)])
                    ->afterStateHydrated(fn (ViewField $component, ?Role $record) => $component->state($record ? app(AccessManager::class)->roleKeys($record) : []))
                    ->dehydrated(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('Role'))->searchable()->weight('bold')
                    ->formatStateUsing(fn (string $state): string => __(User::PLATFORM_ROLES[$state] ?? $state))
                    ->description(fn (Role $record): ?string => $record->getAttribute('description')),
                TextColumn::make('users_count')->label(__('Users'))->numeric(),
                TextColumn::make('permissions_count')->label(__('Permissions'))
                    ->formatStateUsing(fn (Role $record, $state): string => self::isSuper($record) ? __('All') : $state.' / '.count(app(PermissionRegistry::class)->keys())),
                TextColumn::make('is_system')->label(__('Type'))->badge()
                    ->state(fn (Role $record): string => $record->getAttribute('is_system') ? __('System') : __('Custom'))
                    ->color(fn (Role $record): string => $record->getAttribute('is_system') ? 'gray' : 'primary'),
                TextColumn::make('created_at')->label(__('Created'))->date()->sortable(),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (Role $record): bool => ! self::isSuper($record)),
                Action::make('duplicate')->label(__('Duplicate'))->icon('lucide-copy')
                    ->authorize(fn (): bool => self::allowed('roles.manage'))
                    ->schema([TextInput::make('name')->label(__('New role name'))->required()->alphaDash()->maxLength(60)])
                    ->action(function (Role $record, array $data): void {
                        $manager = app(AccessManager::class);
                        $copy = Role::query()->create(['name' => $data['name'], 'guard_name' => 'web', 'tenant_id' => User::PLATFORM_TEAM, 'description' => $record->getAttribute('description')]);
                        $manager->syncRolePermissions($copy, self::isSuper($record) ? app(PermissionRegistry::class)->keys() : $manager->roleKeys($record), auth()->user());
                        $manager->log(auth()->user(), $copy, 'role.created', 'Duplicated role '.$record->name.' as '.$copy->name);
                        Notification::make()->title(__('Role duplicated.'))->success()->send();
                    }),
                Action::make('delete')->label(__('Delete'))->icon('lucide-trash-2')->color('danger')
                    ->authorize(fn (): bool => self::allowed('roles.manage'))
                    ->visible(fn (Role $record): bool => ! $record->getAttribute('is_system') && ! self::isSuper($record))
                    ->requiresConfirmation()
                    ->schema(fn (Role $record): array => (int) $record->getAttribute('users_count') > 0 ? [
                        Select::make('move_to')->label(__(':n users have this role. Move them to', ['n' => $record->getAttribute('users_count')]))->required()
                            ->options(fn (): array => Role::query()->where('tenant_id', User::PLATFORM_TEAM)->whereKeyNot($record->id)->where('name', '!=', User::SUPER_ADMIN)->pluck('name', 'id')->all()),
                    ] : [])
                    ->action(function (Role $record, array $data): void {
                        if (! empty($data['move_to'])) {
                            DB::table('model_has_roles')->where('role_id', $record->id)->where('tenant_id', User::PLATFORM_TEAM)
                                ->whereNotExists(fn ($q) => $q->from('model_has_roles as m2')->whereColumn('m2.model_id', 'model_has_roles.model_id')->where('m2.role_id', $data['move_to']))
                                ->update(['role_id' => $data['move_to']]);
                            DB::table('model_has_roles')->where('role_id', $record->id)->delete();
                        }
                        app(AccessManager::class)->log(auth()->user(), null, 'role.deleted', 'Deleted role '.$record->name, ['moved_to' => $data['move_to'] ?? null]);
                        $record->delete();
                        app(PermissionRegistrar::class)->forgetCachedPermissions();
                        Notification::make()->title(__('Role deleted.'))->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => RoleResource\ListRoles::route('/'),
            'create' => RoleResource\CreateRole::route('/create'),
            'edit' => RoleResource\EditRole::route('/{record}/edit'),
        ];
    }
}
