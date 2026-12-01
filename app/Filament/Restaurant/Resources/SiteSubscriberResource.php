<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\SiteSubscriberResource\ManageSiteSubscribers;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\SiteSubscriber;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Newsletter sign-ups from the website, with a CSV export. */
class SiteSubscriberResource extends RestaurantResource
{
    protected static ?string $model = SiteSubscriber::class;

    protected static string $permission = 'website';

    protected static ?string $module = 'website';

    protected static ?string $slug = 'website/subscribers';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-mail-open';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 31;

    public static function getModelLabel(): string
    {
        return __('subscriber');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Newsletter subscribers');
    }

    public static function canViewAny(): bool
    {
        return static::moduleOn('website') && (auth()->user()?->can('website.messages') ?? false);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('email')->label(__('Email'))->searchable()->copyable(),
                TextColumn::make('locale')->label(__('Language'))->formatStateUsing(fn (string $state): string => strtoupper($state)),
                TextColumn::make('created_at')->label(__('Signed up'))->dateTime()->sortable(),
            ])
            ->recordActions([DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSiteSubscribers::route('/')];
    }
}
