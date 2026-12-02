<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Models\Media;
use App\Models\TenantSite;
use App\Support\Media\MediaQuota;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage as Disk;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * The media library: every photo the restaurant stores, the storage used against the plan,
 * and uploads for later use. The storage limit applies to every upload (W1 MediaQuota).
 */
class Storage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-images';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 80;

    protected static ?string $slug = 'storage';

    protected string $view = 'filament.restaurant.storage';

    public static function getNavigationLabel(): string
    {
        return __('Media library');
    }

    public function getTitle(): string
    {
        return __('Media library');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('media.view') ?? false;
    }

    /** @return array{used: int, limit: int|null, percent: int, full: bool} */
    public function usage(): array
    {
        $tenant = (int) tenant()?->getTenantKey();
        $quota = app(MediaQuota::class);
        $used = $quota->usedBytes($tenant);
        $limit = $quota->limitBytes($tenant);
        $percent = $limit === null || $limit === 0 ? 0 : (int) min(100, round($used / $limit * 100));

        return ['used' => $used, 'limit' => $limit, 'percent' => $percent, 'full' => $limit !== null && $used >= $limit];
    }

    private function canManage(): bool
    {
        return auth()->user()?->can('settings.edit') ?? false;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label(__('Upload photos'))->icon('lucide-upload')
                ->visible(fn (): bool => $this->canManage())
                ->schema([FileUpload::make('files')->label(__('Photos'))->multiple()->image()->maxSize(5120)->maxFiles(10)->disk('local')->directory('library-uploads')->required()])
                ->action(function (array $data): void {
                    $site = TenantSite::query()->firstOrFail();
                    $added = 0;

                    try {
                        foreach ((array) $data['files'] as $path) {
                            $site->addMedia(Disk::disk('local')->path($path))->toMediaCollection('library');
                            $added++;
                        }
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title(__('Storage is full'))->body(implode(' ', $e->validator->errors()->all()))->persistent()->send();
                    } finally {
                        foreach ((array) $data['files'] as $path) {
                            Disk::disk('local')->delete($path);
                        }
                    }

                    if ($added > 0) {
                        Notification::make()->success()->title(trans_choice(':count photo added|:count photos added', $added, ['count' => $added]))->send();
                    }
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Media::query()->where('tenant_id', tenant()?->getTenantKey()))
            ->defaultSort('size', 'desc')
            ->columns([
                ImageColumn::make('preview')->label(__('Preview'))->state(fn (Media $m): ?string => str_starts_with((string) $m->mime_type, 'image/') ? $m->getUrl() : null)->square(),
                TextColumn::make('file_name')->label(__('File'))->searchable()->limit(40),
                TextColumn::make('collection_name')->label(__('Used for'))->badge()->color('gray')
                    ->formatStateUsing(fn (string $state): string => ['library' => __('Library'), 'photo' => __('Product photo'), 'image' => __('Category image'), 'logo' => __('Branch logo')][$state] ?? $state),
                TextColumn::make('size')->label(__('Size'))->sortable()->formatStateUsing(fn (int $state): string => MediaQuota::human($state)),
                TextColumn::make('created_at')->label(__('Added'))->since(),
            ])
            ->filters([SelectFilter::make('collection_name')->label(__('Used for'))->options(['library' => __('Library'), 'photo' => __('Product photo'), 'image' => __('Category image'), 'logo' => __('Branch logo')])])
            ->recordActions([
                Action::make('copy')->label(__('Copy link'))->icon('lucide-link')->color('gray')
                    ->url(fn (Media $m): string => $m->getUrl())->openUrlInNewTab(),
                DeleteAction::make()->visible(fn (): bool => $this->canManage())
                    ->modalDescription(fn (Media $m): string => $m->collection_name === 'library' ? __('The photo is deleted.') : __('This photo is in use. Deleting it removes it from where it is shown.')),
            ]);
    }
}
