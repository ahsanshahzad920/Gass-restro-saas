<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Actions\Security\SignOutEverywhere;
use App\Actions\Staff\ChangeStaffRoles;
use App\Actions\Staff\PosPin;
use App\Enums\MembershipStatus;
use App\Filament\Restaurant\Resources\StaffResource\ManageStaff;
use App\Filament\Restaurant\RestaurantResource;
use App\Filament\Support\Autofill;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\User;
use App\Support\Branches\BranchAccess;
use App\Support\Staff\AssignableRoles;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class StaffResource extends RestaurantResource
{
    protected static ?string $model = Membership::class;

    protected static string $permission = 'staff';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-users';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'staff';

    public static function getModelLabel(): string
    {
        return __('staff member');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Staff');
    }

    public static function table(Table $table): Table
    {
        $user = fn (Membership $m): User => $m->user()->firstOrFail();
        $self = fn (Membership $m): bool => $m->user_id === auth()->id();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user.roles', 'branches']))
            ->columns([
                TextColumn::make('user.name')->label(__('Name'))->searchable()->description(fn (Membership $m): ?string => $m->user?->email),
                TextColumn::make('roles')->label(__('Roles'))->badge()
                    ->state(fn (Membership $m): array => $m->user?->roles->pluck('name')->all() ?? []),
                TextColumn::make('branches.name')->label(__('Branches'))->badge()->color('gray')->placeholder(__('All or main')),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (MembershipStatus $state): string => $state === MembershipStatus::Active ? __('Active') : __('Suspended'))
                    ->color(fn (MembershipStatus $state): string => $state === MembershipStatus::Active ? 'success' : 'danger'),
                IconColumn::make('pos_pin')->label(__('POS PIN'))->boolean()->state(fn (Membership $m): bool => $m->pos_pin !== null),
                TextColumn::make('pos_pin_locked_until')->label(__('PIN locked'))->since()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_active_at')->label(__('Last active'))->since()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options([MembershipStatus::Active->value => __('Active'), MembershipStatus::Disabled->value => __('Suspended')]),
            ])
            ->recordActions([ActionGroup::make([
                Action::make('access')->label(__('Roles and branches'))->icon('lucide-shield')
                    ->visible(fn (): bool => static::allowed('update'))
                    ->fillForm(fn (Membership $m): array => ['roles' => $m->user?->roles->pluck('name')->all(), 'branches' => $m->branches->modelKeys()])
                    ->schema([
                        CheckboxList::make('roles')->label(__('Roles'))->required()->options(fn (): array => app(AssignableRoles::class)->options(auth()->user())),
                        CheckboxList::make('branches')->label(__('Branches'))->columns(2)
                            ->helperText(__('Leave empty for the main branch, or every branch for owners and managers.'))
                            ->options(fn (): array => Branch::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                    ])
                    ->action(function (Membership $m, array $data): void {
                        // Guard failures here (an un-grantable role, or stripping the last Owner) throw a
                        // ValidationException whose key doesn't map to the nested action-modal field path, so
                        // Filament can't show it and the modal sat silent. Surface it as a toast and halt.
                        try {
                            $roles = app(AssignableRoles::class);
                            foreach ($data['roles'] as $name) {
                                $role = $roles->find($name);
                                if ($role === null || ! $roles->mayGrant(auth()->user(), $role)) {
                                    throw ValidationException::withMessages(['roles' => __('You cannot give someone this role.')]);
                                }
                            }
                            app(ChangeStaffRoles::class)->roles($m, array_values($data['roles']), auth()->user());
                            app(BranchAccess::class)->limit($m, array_map(intval(...), $data['branches'] ?? []));
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();

                            throw new Halt;
                        }
                        Notification::make()->success()->title(__('Access saved'))->send();
                    }),
                Action::make('pin')->label(__('Set POS PIN'))->icon('lucide-key-round')
                    ->visible(fn (): bool => static::allowed('pin.set') || (auth()->user()?->can('staff.pin.set') ?? false))
                    ->schema([TextInput::make('pin')->label(__('New PIN'))->password()->revealable()->required()->autocomplete('new-password')->extraInputAttributes(Autofill::IGNORE, merge: true)->regex('/^\d{4,6}$/')
                        ->helperText(__('4 to 6 digits. Staff tap their own name first, so two people may share a PIN.'))])
                    ->action(function (Membership $m, array $data): void {
                        app(PosPin::class)->set($m, $data['pin']);
                        activity('staff')->causedBy(auth()->user())->performedOn($m)->event('pos_pin.set')->log('POS PIN set');
                        Notification::make()->success()->title(__('PIN saved'))->send();
                    }),
                Action::make('unlock')->label(__('Unlock PIN'))->icon('lucide-lock-open')
                    ->visible(fn (Membership $m): bool => $m->pos_pin_locked_until?->isFuture() === true && (auth()->user()?->can('staff.pin.unlock') ?? false))
                    ->requiresConfirmation()
                    ->action(function (Membership $m): void {
                        app(PosPin::class)->unlock($m, auth()->user());
                        Notification::make()->success()->title(__('PIN unlocked'))->send();
                    }),
                Action::make('suspend')
                    ->label(fn (Membership $m): string => $m->status === MembershipStatus::Active ? __('Suspend') : __('Reactivate'))
                    ->icon(fn (Membership $m): string => $m->status === MembershipStatus::Active ? 'lucide-user-x' : 'lucide-user-check')
                    ->color(fn (Membership $m): string => $m->status === MembershipStatus::Active ? 'danger' : 'success')
                    ->visible(fn (Membership $m): bool => static::allowed('update') && ! $self($m))
                    ->requiresConfirmation()
                    ->action(function (Membership $m): void {
                        $next = $m->status === MembershipStatus::Active ? MembershipStatus::Disabled : MembershipStatus::Active;
                        // Suspending the last active Owner is refused in ChangeStaffRoles; show that as a toast.
                        try {
                            app(ChangeStaffRoles::class)->status($m, $next, auth()->user());
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();

                            throw new Halt;
                        }
                        if ($next !== MembershipStatus::Active) {
                            app(SignOutEverywhere::class)->handle($m->user()->firstOrFail(), auth()->user());
                        }
                        Notification::make()->success()->title($next === MembershipStatus::Active ? __('Access restored') : __('Suspended and signed out'))->send();
                    }),
                Action::make('signOut')->label(__('Sign out of all devices'))->icon('lucide-log-out')
                    ->visible(fn (): bool => auth()->user()?->can('staff.sessions.revoke') ?? false)
                    ->requiresConfirmation()
                    ->modalDescription(__('This person uses one account for every restaurant they work at, so they are signed out everywhere. They can sign in again.'))
                    ->action(function (Membership $m) use ($user): void {
                        app(SignOutEverywhere::class)->handle($user($m), auth()->user());
                        Notification::make()->success()->title(__('Signed out everywhere'))->send();
                    }),
            ])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageStaff::route('/')];
    }
}
