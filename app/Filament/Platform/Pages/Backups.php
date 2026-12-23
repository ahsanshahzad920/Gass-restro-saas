<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Models\PlatformBackup;
use App\Support\Backups\PlatformBackups;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use UnitEnum;

/** Whole-platform database backups, inside the normal admin panel (sidebar + topbar). Super admin only. */
class Backups extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-database-backup';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'backups';

    protected string $view = 'filament.platform.backups';

    public static function getNavigationLabel(): string
    {
        return __('Database backups');
    }

    public function getTitle(): string
    {
        return __('Database backups');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        app(PlatformBackups::class)->sync();
    }

    /** @return Collection<int, PlatformBackup> */
    public function backups(): Collection
    {
        return PlatformBackup::query()->with('restoredBy')->latest('id')->limit(50)->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backupNow')->label(__('Back up now'))->icon('lucide-database-backup')
                ->requiresConfirmation()->modalDescription(__('Make a database backup now.'))
                ->action(function (): void {
                    $made = app(PlatformBackups::class)->make('manual');
                    $made !== null
                        ? Notification::make()->success()->title(__('Backup made.'))->send()
                        : Notification::make()->danger()->title(__('The backup could not be made. Check the backup settings.'))->send();
                }),
        ];
    }

    /** Restore a backup, behind the admin's password and a typed confirmation. */
    public function restoreAction(): Action
    {
        return Action::make('restore')->label(__('Restore'))->color('danger')->link()
            ->modalHeading(__('Restore this backup'))
            ->modalDescription(__('This replaces every restaurant’s data. A safety backup is made first, and a file that fails its integrity check is refused.'))
            ->schema([
                TextInput::make('password')->label(__('Your password'))->password()->required()->currentPassword()->autocomplete('current-password'),
                TextInput::make('confirm')->label(__('Type RESTORE to confirm'))->required()->rule('in:RESTORE'),
            ])
            ->action(function (array $arguments): void {
                $backup = PlatformBackup::query()->findOrFail((int) ($arguments['backup'] ?? 0));
                try {
                    app(PlatformBackups::class)->restore($backup, auth()->user());
                    Notification::make()->success()->title(__('Database restored. A safety backup was made first.'))->send();
                } catch (\Throwable $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                }
            });
    }
}
