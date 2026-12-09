<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\WebsiteGalleryResource\ManageWebsiteGallery;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\GalleryImage;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Website gallery photos. Uploads go through the media library and count against the storage limit. */
class WebsiteGalleryResource extends RestaurantResource
{
    protected static ?string $model = GalleryImage::class;

    protected static string $permission = 'website';

    protected static ?string $module = 'website';

    protected static ?string $slug = 'website/gallery';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-images';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 14;

    public static function getModelLabel(): string
    {
        return __('photo');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Gallery');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            // Most browsers send a .jfif (a JPEG) as application/octet-stream, so an image/* filter
            // alone turns it away. What the file really is still decides: the media collection only
            // accepts PNG, JPEG and WebP, read from the file's own content.
            SpatieMediaLibraryFileUpload::make('image')->label(__('Photo'))->collection('image')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/octet-stream'])
                ->maxSize(5120)->imageEditor()->required()->columnSpanFull(),
            Translatable::fields('caption', 'Caption', required: false),
            Toggle::make('is_visible')->label(__('Show on the website'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                SpatieMediaLibraryImageColumn::make('image')->label(__('Photo'))->collection('image')->conversion('thumb')->defaultImageUrl(null),
                TextColumn::make('caption')->label(__('Caption'))->placeholder('—')->limit(60),
                ToggleColumn::make('is_visible')->label(__('Shown'))->disabled(fn (): bool => ! static::allowed('update')),
            ])
            ->recordActions([
                EditAction::make()->mutateRecordDataUsing(fn (array $data, GalleryImage $record): array => Translatable::fill($data, $record, ['caption']))
                    ->mutateDataUsing(fn (array $data): array => Translatable::clean($data, ['caption'])),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageWebsiteGallery::route('/')];
    }
}
