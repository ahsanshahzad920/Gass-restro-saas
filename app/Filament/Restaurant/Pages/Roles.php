<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Enums\TenantRole;
use App\Models\User;
use App\Support\Modules\PermissionLabels;
use App\Support\Staff\AssignableRoles;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Unique;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use UnitEnum;

/**
 * Default roles are shared and read-only. An Owner copies one and edits the copy.
 * New permissions never reach copies by themselves: the screen lists what is new since the last review.
 */
class Roles extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-shield-check';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'roles';

    protected string $view = 'filament.restaurant.roles';

    public static function getNavigationLabel(): string
    {
        return __('Roles');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('roles.viewAny') ?? false;
    }

    /**
     * Permission names added after this role was last reviewed.
     *
     * @return list<string>
     */
    public static function newSince(Role $role): array
    {
        if ($role->getAttribute('tenant_id') === null) {
            return [];
        }

        $since = $role->getAttribute('permissions_reviewed_at') ?? $role->created_at;

        return Permission::query()->where('created_at', '>', $since)->pluck('name')->all();
    }

    public function rolesWithNews(): int
    {
        return app(AssignableRoles::class)->all()->filter(fn (Role $role): bool => self::newSince($role) !== [])->count();
    }

    public function table(Table $table): Table
    {
        $custom = fn (Role $role): bool => $role->getAttribute('tenant_id') !== null;
        $can = fn (string $ability): bool => auth()->user()?->can("roles.{$ability}") ?? false;

        return $table
            ->query(fn () => Role::query()->withCount('permissions')
                ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', tenant()?->getTenantKey()))
                ->where('name', '!=', User::SUPER_ADMIN))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('Role'))
                    ->formatStateUsing(fn (string $state): string => TenantRole::tryFrom($state)?->label() ?? $state)
                    ->description(fn (Role $role): string => $custom($role)
                        ? __('Copy of :role', ['role' => TenantRole::tryFrom((string) $role->getAttribute('based_on'))?->label() ?? '—'])
                        : __('Default, cannot be changed')),
                TextColumn::make('permissions_count')->label(__('Permissions'))->numeric(),
                TextColumn::make('news')->label(__('New permissions'))->badge()->color('warning')
                    ->state(fn (Role $role): ?string => ($n = count(self::newSince($role))) > 0 ? __(':count to review', ['count' => $n]) : null),
            ])
            ->recordActions([
                Action::make('copy')->label(__('Copy'))->icon('lucide-copy')
                    ->visible(fn (Role $role): bool => $can('create') && $role->name !== TenantRole::Owner->value)
                    ->schema([$this->nameField()])
                    ->fillForm(fn (Role $role): array => ['name' => __(':role (copy)', ['role' => TenantRole::tryFrom($role->name)?->label() ?? $role->name])])
                    ->action(function (Role $role, array $data): void {
                        $copy = Role::query()->create(['name' => $data['name'], 'guard_name' => 'web', 'tenant_id' => tenant()?->getTenantKey()]);
                        $copy->forceFill(['based_on' => $role->getAttribute('based_on') ?? $role->name, 'permissions_reviewed_at' => now()])->save();
                        $copy->syncPermissions($role->permissions);
                        activity('roles')->causedBy(auth()->user())->performedOn($copy)->event('role.copied')->withProperties(['from' => $role->name])->log('Role copied');
                        Notification::make()->success()->title(__('Role copied'))->send();
                    }),
                Action::make('edit')->label(__('Edit'))->icon('lucide-pencil')->slideOver()->modalWidth('4xl')
                    ->visible(fn (Role $role): bool => $can('update') && $custom($role))
                    ->fillForm(fn (Role $role): array => ['name' => $role->name, ...$this->checked($role)])
                    ->schema(fn (Role $role): array => $this->editor($role))
                    ->action(fn (Role $role, array $data) => $this->save($role, $data)),
                Action::make('delete')->label(__('Delete'))->icon('lucide-trash-2')->color('danger')
                    ->visible(fn (Role $role): bool => $can('delete') && $custom($role))
                    ->requiresConfirmation()
                    ->action(function (Role $role): void {
                        // A confirmation action has no form field, so a ValidationException here would be
                        // swallowed (modal just closes, nothing deleted, no message). Toast and halt instead.
                        if (DB::table('model_has_roles')->where('role_id', $role->id)->exists()) {
                            Notification::make()->danger()->title(__('Still in use'))
                                ->body(__('Someone still has this role. Give them another role first.'))->send();

                            throw new Halt;
                        }
                        $role->delete();
                        Notification::make()->success()->title(__('Role deleted'))->send();
                    }),
            ]);
    }

    private function nameField(?Role $ignore = null): TextInput
    {
        return TextInput::make('name')->label(__('Name'))->required()->maxLength(60)
            ->notIn(array_map(fn (TenantRole $r) => $r->value, TenantRole::cases()))
            ->unique('roles', 'name', ignorable: $ignore, modifyRuleUsing: fn (Unique $rule) => $rule->where('tenant_id', tenant()?->getTenantKey()));
    }

    /** @return array<string, list<string>> One field per module */
    private function checked(Role $role): array
    {
        $names = $role->permissions->pluck('name')->all();
        $fields = [];

        foreach (app(PermissionLabels::class)->grouped() as $module => $permissions) {
            $fields['module_'.md5($module)] = array_values(array_intersect($names, array_keys($permissions)));
        }

        return $fields;
    }

    /** @return list<mixed> */
    private function editor(Role $role): array
    {
        $new = self::newSince($role);
        $fields = [$this->nameField($role)];

        if ($new !== []) {
            $fields[] = Section::make(__('New permissions available'))->icon('lucide-sparkles')->schema([
                Text::make(__('These were added since this role was last reviewed. They are off until you tick them. Saving marks them as reviewed.')),
                Text::make(implode(', ', $new)),
            ]);
        }

        foreach (app(PermissionLabels::class)->grouped() as $module => $permissions) {
            $fields[] = Section::make($module)->collapsible()->schema([
                CheckboxList::make('module_'.md5($module))->hiddenLabel()->bulkToggleable()->columns(2)
                    ->options($permissions)
                    ->descriptions(array_map(fn (string $name): string => $name, array_combine(array_keys($permissions), array_keys($permissions)))),
            ]);
        }

        return $fields;
    }

    /** @param array<string, mixed> $data */
    private function save(Role $role, array $data): void
    {
        $chosen = [];

        foreach ($data as $key => $value) {
            if (str_starts_with($key, 'module_') && is_array($value)) {
                $chosen = [...$chosen, ...$value];
            }
        }

        $before = $role->permissions->pluck('name')->all();
        $role->forceFill(['name' => $data['name'], 'permissions_reviewed_at' => now()])->save();
        $role->syncPermissions($chosen);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        activity('roles')->causedBy(auth()->user())->performedOn($role)->event('role.updated')
            ->withProperties(['old' => ['permissions' => $before], 'attributes' => ['permissions' => $chosen]])->log('Role permissions changed');

        Notification::make()->success()->title(__('Role saved'))->send();
    }
}
