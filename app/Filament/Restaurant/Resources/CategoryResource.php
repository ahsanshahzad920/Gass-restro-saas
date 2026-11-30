<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\CategoryResource\ManageCategories;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\MenuCategory;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use UnitEnum;

class CategoryResource extends RestaurantResource
{
    protected static ?string $model = MenuCategory::class;

    protected static string $permission = 'categories';

    protected static ?string $module = 'catalog';

    protected static ?string $slug = 'categories';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-layout-grid';

    protected static string|UnitEnum|null $navigationGroup = 'Menu & Catalog';

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('category');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Categories');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Translatable::fields('name', 'Name'),
            Translatable::fields('description', 'Description', textarea: true, required: false),
            SpatieMediaLibraryFileUpload::make('image')->label(__('Image'))->collection('image')->image()->maxSize(5120)->imageEditor(),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->modifyQueryUsing(fn ($query) => $query->withCount('items'))
            ->columns([
                SpatieMediaLibraryImageColumn::make('image')->label(__('Image'))->collection('image')->circular()->defaultImageUrl(null),
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('items_count')->label(__('Products'))->numeric(),
                ToggleColumn::make('is_active')->label(__('Active'))->disabled(fn (): bool => ! static::allowed('update')),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([
                EditAction::make()->mutateRecordDataUsing(fn (array $data, MenuCategory $record): array => Translatable::fill($data, $record, ['name', 'description']))
                    ->mutateDataUsing(fn (array $data): array => Translatable::clean($data, ['name', 'description'])),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }
}
