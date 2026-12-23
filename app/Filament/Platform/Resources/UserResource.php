<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\PlatformResource;
use App\Filament\Support\Autofill;
use App\Models\User;
use App\Support\Platform\AccessManager;
use App\Support\Platform\PermissionRegistry;
use App\Support\Platform\PlatformAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use UnitEnum;

/** Platform users: invites, roles, per-person allow/deny overrides, security and activity. */
class UserResource extends PlatformResource
{
    protected static ?string $model = User::class;

    protected static string $permissionModule = 'users';

    protected static array $permissionAbilities = ['view_any', 'view'];

    protected static array $abilityMap = ['create' => 'users.manage', 'update' => 'users.manage', 'delete' => 'users.manage'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-user-cog';

    protected static string|UnitEnum|null $navigationGroup = 'Users & Access';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'users';

    protected static ?string $recordTitleAttribute = 'name';

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        /** @var User $record */
        return $record->name;
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var User $record */
        return [__('Email') => $record->email];
    }

    public static function getGlobalSearchResultUrl(Model $record): string
    {
        /** @var User $record */
        return static::getUrl('edit', ['record' => $record]);
    }

    public static function getModelLabel(): string
    {
        return __('platform user');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Users');
    }

    /** @return Builder<User> Everyone with a platform role, plus open invites. */
    public static function getEloquentQuery(): Builder
    {
        return User::query()->where(fn (Builder $q) => $q->whereHas('platformRoles')->orWhereNotNull('invite_token'));
    }

    /** @return array<string, string> */
    public static function roleOptions(): array
    {
        $isSuper = auth()->user()?->isSuperAdmin() ?? false;

        return Role::query()->where('tenant_id', User::PLATFORM_TEAM)->orderBy('name')->pluck('name', 'name')
            ->filter(fn (string $name): bool => $isSuper || $name !== User::SUPER_ADMIN)
            ->map(fn (string $name): string => __(User::PLATFORM_ROLES[$name] ?? $name))->all();
    }

    /** Why Deactivate/Remove is unavailable for this person (the server guard in AccessManager still applies). */
    public static function protectedReason(User $u): ?string
    {
        return match (true) {
            $u->isSuperAdmin() && $u->deactivated_at === null && app(AccessManager::class)->activeSuperAdmins() <= 1 => __('Last super admin'),
            $u->id === auth()->id() => __('This is your own account'),
            default => null,
        };
    }

    public static function status(User $u): string
    {
        return match (true) {
            $u->deactivated_at !== null => 'Deactivated',
            $u->locked_until?->isFuture() === true => 'Locked',
            $u->invite_token !== null && $u->invite_accepted_at === null => 'Invited',
            default => 'Active',
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make(__('Profile'))->columns(2)->schema([
                    TextInput::make('name')->label(__('Name'))->required()->maxLength(120),
                    TextInput::make('email')->label(__('Email'))->email()->required()->maxLength(190)->unique(ignoreRecord: true)
                        ->helperText(fn (?User $record): ?string => $record ? __('Changing it asks the person to verify the new address.') : null),
                    TextInput::make('phone')->label(__('Phone'))->tel()->maxLength(32)->visibleOn('edit'),
                    Select::make('timezone')->label(__('Timezone'))->searchable()->options(fn (): array => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))->visibleOn('edit'),
                    Select::make('locale')->label(__('Language'))->options(['en' => 'English', 'ar' => 'العربية', 'ur' => 'اردو'])->visibleOn('edit'),
                ]),
                Tab::make(__('Roles & permissions'))->schema([
                    Select::make('roles')->label(__('Roles'))->multiple()->options(fn (): array => self::roleOptions())->live()
                        ->afterStateHydrated(fn (Select $component, ?User $record) => $component->state($record ? app(PlatformAccess::class)->roles($record) : []))
                        ->helperText(__('Only a Super admin can give or take the Super admin role.')),
                    ViewField::make('overrides')->label(__('Effective permissions'))->view('filament.platform.permission-matrix')
                        ->viewData(fn (Get $get): array => ['mode' => 'user', 'inherited' => self::inherited((array) $get('roles'))])
                        ->afterStateHydrated(fn (ViewField $component, ?User $record) => $component->state($record ? (object) app(PlatformAccess::class)->overrides($record) : (object) []))
                        ->helperText(__('Allow grants one extra permission, Deny blocks it even when a role gives it. Add a date for temporary access.')),
                ]),
                Tab::make(__('Security'))->visibleOn('edit')->schema([
                    ViewField::make('security')->hiddenLabel()->view('filament.platform.user-security')->dehydrated(false),
                ]),
                Tab::make(__('Activity'))->visibleOn('edit')->schema([
                    ViewField::make('activity')->hiddenLabel()->view('filament.platform.user-activity')->dehydrated(false),
                ]),
            ]),
        ]);
    }

    /**
     * @param  list<string>  $roles
     * @return array<string, list<string>> Permission key => roles (of the chosen roles) that give it.
     */
    public static function inherited(array $roles): array
    {
        if (in_array(User::SUPER_ADMIN, $roles, true)) {
            return array_fill_keys(app(PermissionRegistry::class)->keys(), [__('Super admin')]);
        }
        $out = [];
        $rows = DB::table('role_has_permissions')->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('roles.tenant_id', User::PLATFORM_TEAM)->whereIn('roles.name', $roles)->where('permissions.name', 'like', 'platform.%')->whereNull('permissions.orphaned_at')
            ->get(['permissions.name', 'roles.name as role']);
        foreach ($rows as $r) {
            $out[substr((string) $r->name, 9)][] = __(User::PLATFORM_ROLES[(string) $r->role] ?? (string) $r->role);
        }

        return $out;
    }

    public static function table(Table $table): Table
    {
        $manager = fn (): AccessManager => app(AccessManager::class);
        $guard = function (callable $call): void {
            try {
                $call();
                Notification::make()->title(__('Done.'))->success()->send();
            } catch (ValidationException $e) {
                Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
            }
        };

        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->sortable()->description(fn (User $record): string => $record->email)
                    ->prefix(fn (User $record) => new HtmlString('<span class="me-2 inline-grid size-8 place-items-center rounded-full bg-primary-100 text-xs font-bold text-primary-800">'.e(collect(explode(' ', $record->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('')).'</span>')),
                TextColumn::make('email')->searchable()->hidden(),
                TextColumn::make('platform_roles')->label(__('Roles'))->badge()
                    ->state(fn (User $record): array => array_map(fn (string $r): string => __(User::PLATFORM_ROLES[$r] ?? $r), app(PlatformAccess::class)->roles($record))),
                TextColumn::make('status')->label(__('Status'))->badge()->state(fn (User $record): string => __(self::status($record)))
                    ->color(fn (User $record): string => match (self::status($record)) {
                        'Active' => 'success', 'Invited' => 'info', 'Locked' => 'warning', default => 'danger'
                    }),
                IconColumn::make('two_factor_confirmed_at')->label(__('2FA'))->boolean()->state(fn (User $record): bool => $record->two_factor_confirmed_at !== null),
                TextColumn::make('last_login_at')->label(__('Last sign-in'))->since()->sortable()->placeholder(__('Never'))->description(fn (User $record): ?string => $record->last_login_ip),
                TextColumn::make('created_at')->label(__('Created'))->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('role')->label(__('Role'))->options(fn (): array => self::roleOptions())
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->whereHas('platformRoles', fn (Builder $r) => $r->where('roles.name', $data['value'])) : $query),
                SelectFilter::make('status')->label(__('Status'))->options(['active' => __('Active'), 'invited' => __('Invited'), 'deactivated' => __('Deactivated'), 'locked' => __('Locked')])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'active' => $query->whereNull('deactivated_at')->whereNull('invite_token'),
                        'invited' => $query->whereNotNull('invite_token')->whereNull('invite_accepted_at'),
                        'deactivated' => $query->whereNotNull('deactivated_at'),
                        'locked' => $query->where('locked_until', '>', now()),
                        default => $query,
                    }),
                TernaryFilter::make('two_factor')->label(__('Two-factor'))->queries(true: fn (Builder $q) => $q->whereNotNull('two_factor_confirmed_at'), false: fn (Builder $q) => $q->whereNull('two_factor_confirmed_at')),
                SelectFilter::make('idle')->label(__('Last sign-in'))->options(['30' => __('Over 30 days ago'), '90' => __('Over 90 days ago')])
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->where(fn (Builder $q) => $q->whereNull('last_login_at')->orWhere('last_login_at', '<', now()->subDays((int) $data['value']))) : $query),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('deactivate')->label(__('Deactivate'))->icon('lucide-user-x')->color('danger')
                    ->authorize(fn (): bool => self::allowed('users.manage'))->visible(fn (User $record): bool => $record->deactivated_at === null)
                    ->disabled(fn (User $record): bool => self::protectedReason($record) !== null)->tooltip(fn (User $record): ?string => self::protectedReason($record))
                    ->requiresConfirmation()->modalDescription(__('They are signed out everywhere at once.'))
                    ->action(fn (User $record) => $guard(fn () => $manager()->deactivate($record, auth()->user()))),
                Action::make('reactivate')->label(__('Reactivate'))->icon('lucide-user-check')
                    ->authorize(fn (): bool => self::allowed('users.manage'))->visible(fn (User $record): bool => $record->deactivated_at !== null)
                    ->action(fn (User $record) => $guard(fn () => $manager()->reactivate($record, auth()->user()))),
                // "Log in as" is intentionally not offered for platform staff: impersonating another admin
                // would hand over platform powers. Restaurant owners/staff use the tenant "Sign in as owner".
                Action::make('resetTwoFactor')->label(__('Reset 2FA'))->icon('lucide-shield-x')->color('warning')
                    ->authorize(fn (): bool => self::allowed('users.manage'))
                    ->visible(fn (User $record): bool => $record->two_factor_confirmed_at !== null && ! $record->is(auth()->user()))
                    ->requiresConfirmation()
                    ->modalDescription(__('Signs the person out and makes them set up two-factor again at the next sign-in.'))
                    ->schema([
                        TextInput::make('reason')->label(__('Reason (logged)'))->required()->minLength(5)->maxLength(255),
                        TextInput::make('password')->label(__('Your password'))->password()->required()->currentPassword()->autocomplete('current-password'),
                    ])
                    ->action(function (User $record, array $data): void {
                        if ($record->is(auth()->user())) {
                            Notification::make()->danger()->title(__('You cannot reset your own two-factor authentication.'))->send();

                            return;
                        }
                        app(\App\Actions\Security\ResetTwoFactor::class)->handle($record, $data['reason'], auth()->user());
                        Notification::make()->success()->title(__('Reset. :name will set it up again at the next sign in.', ['name' => $record->name]))->send();
                    }),
                Action::make('remove')->label(__('Remove'))->icon('lucide-trash-2')->color('danger')
                    ->authorize(fn (): bool => self::allowed('users.manage'))
                    ->disabled(fn (User $record): bool => self::protectedReason($record) !== null)->tooltip(fn (User $record): ?string => self::protectedReason($record))
                    ->schema(fn (User $record): array => [TextInput::make('confirm')->autocomplete('off')->extraInputAttributes(Autofill::IGNORE, merge: true)->label(__('Type :email to confirm', ['email' => $record->email]))->required()->in([$record->email])])
                    ->modalDescription(__('Removes every platform role and permission and deactivates the account. The audit trail stays.'))
                    ->action(fn (User $record) => $guard(fn () => $manager()->remove($record, auth()->user()))),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkDeactivate')->label(__('Deactivate'))->icon('lucide-user-x')->color('danger')->requiresConfirmation()
                        ->authorize(fn (): bool => self::allowed('users.manage'))
                        ->action(fn (Collection $records) => $guard(fn () => self::eachUser($records, fn (User $u) => $manager()->deactivate($u, auth()->user())))),
                    BulkAction::make('bulkReactivate')->label(__('Reactivate'))->icon('lucide-user-check')
                        ->authorize(fn (): bool => self::allowed('users.manage'))
                        ->action(fn (Collection $records) => $guard(fn () => self::eachUser($records, fn (User $u) => $manager()->reactivate($u, auth()->user())))),
                    BulkAction::make('assignRole')->label(__('Assign role'))->icon('lucide-shield-plus')
                        ->authorize(fn (): bool => self::allowed('users.manage'))
                        ->schema([Select::make('role')->label(__('Role'))->options(fn (): array => self::roleOptions())->required()])
                        ->action(fn (Collection $records, array $data) => $guard(fn () => self::eachUser($records, fn (User $u) => $manager()->setUserRoles($u, [...app(PlatformAccess::class)->roles($u), $data['role']], auth()->user())))),
                    BulkAction::make('removeRole')->label(__('Remove role'))->icon('lucide-shield-minus')
                        ->authorize(fn (): bool => self::allowed('users.manage'))
                        ->schema([Select::make('role')->label(__('Role'))->options(fn (): array => self::roleOptions())->required()])
                        ->action(fn (Collection $records, array $data) => $guard(fn () => self::eachUser($records, fn (User $u) => $manager()->setUserRoles($u, array_values(array_diff(app(PlatformAccess::class)->roles($u), [$data['role']])), auth()->user())))),
                ]),
            ]);
    }

    /** @param Collection<int, Model> $records */
    private static function eachUser(Collection $records, callable $call): void
    {
        foreach ($records as $u) {
            if ($u instanceof User) {
                $call($u);
            }
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => UserResource\ListUsers::route('/'),
            'create' => UserResource\CreateUser::route('/create'),
            'edit' => UserResource\EditUser::route('/{record}/edit'),
        ];
    }
}
