<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Models\User;
use App\Support\Platform\AccessManager;
use App\Support\Platform\PermissionRegistry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Permission;
use UnitEnum;

/** Every Platform permission (read-only), the roles that have it, and orphaned ones. */
class Permissions extends Page implements HasTable
{
    use HasPlatformPermission, InteractsWithTable;

    protected static ?string $permission = 'permissions.access';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-list-checks';

    protected static string|UnitEnum|null $navigationGroup = 'Users & Access';

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'permissions';

    protected string $view = 'filament.platform.table-page';

    public static function getNavigationLabel(): string
    {
        return __('Permissions');
    }

    public function getTitle(): string
    {
        return __('Permissions');
    }

    public function table(Table $table): Table
    {
        $registry = app(PermissionRegistry::class);

        return $table
            ->query(Permission::query()->where('name', 'like', PermissionRegistry::PREFIX.'%')->where('name', '!=', 'platform.admin')
                ->with(['roles' => fn ($q) => $q->where('roles.tenant_id', User::PLATFORM_TEAM)]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('label')->label(__('Permission'))->state(fn (Permission $record): string => $registry->label(substr($record->name, 9)))
                    ->description(fn (Permission $record): string => substr($record->name, 9)),
                TextColumn::make('name')->label(__('Key'))->searchable()->hidden(),
                TextColumn::make('sensitive')->label('')->badge()->color('danger')
                    ->state(fn (Permission $record): ?string => in_array(substr($record->name, 9), PermissionRegistry::SENSITIVE, true) ? __('Sensitive') : null),
                TextColumn::make('roles.name')->label(__('Roles'))->badge()->placeholder(__('Super admin only'))
                    ->formatStateUsing(fn (string $state): string => __(User::PLATFORM_ROLES[$state] ?? $state)),
                TextColumn::make('orphaned_at')->label(__('Orphaned'))->since()->placeholder('—')->color('warning'),
            ])
            ->filters([
                TernaryFilter::make('orphaned')->label(__('Orphaned'))
                    ->queries(true: fn (Builder $query) => $query->whereNotNull('orphaned_at'), false: fn (Builder $query) => $query->whereNull('orphaned_at')),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')->label(__('Sync permissions'))->icon('lucide-refresh-cw')
                ->authorize(fn (): bool => auth()->user()?->canPlatform('roles.manage') ?? false)
                ->action(function (): void {
                    $r = app(AccessManager::class)->syncPermissions();
                    app(AccessManager::class)->log(auth()->user(), null, 'permissions.synced', 'Synced permissions', $r);
                    Notification::make()->title(__(':c created, :r restored, :o marked orphaned.', ['c' => $r['created'], 'r' => $r['restored'], 'o' => $r['orphaned']]))->success()->send();
                }),
        ];
    }
}
