<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Models\Media;
use App\Support\Media\MediaQuota;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

/** Storage use against the plan limit, and the largest files. */
class Storage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-hard-drive';

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'storage';

    protected string $view = 'filament.restaurant.storage';

    public static function getNavigationLabel(): string
    {
        return __('Storage');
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

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Media::query()->where('tenant_id', tenant()?->getTenantKey()))
            ->defaultSort('size', 'desc')
            ->columns([
                TextColumn::make('file_name')->label(__('File'))->searchable()->limit(40),
                TextColumn::make('collection_name')->label(__('Used for'))->badge()->color('gray'),
                TextColumn::make('size')->label(__('Size'))->sortable()->formatStateUsing(fn (int $state): string => MediaQuota::human($state)),
                TextColumn::make('created_at')->label(__('Added'))->since(),
            ]);
    }
}
