<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\SiteBlock;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * One screen per kind of website content stored in site_blocks (hero slides, promo banners,
 * testimonials, team members, FAQ). Each subclass sets the type and its own fields.
 */
abstract class WebsiteBlockResource extends RestaurantResource
{
    protected static ?string $model = SiteBlock::class;

    protected static string $permission = 'website';

    protected static ?string $module = 'website';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    /** The site_blocks type this screen manages. */
    protected static string $type = 'hero';

    /** @var list<string> */
    protected const array TRANSLATED = ['title', 'subtitle', 'body', 'link_label'];

    /** @return array<int, mixed> */
    abstract protected static function fields(): array;

    protected static function withImage(): bool
    {
        return true;
    }

    /** @return Builder<SiteBlock> */
    public static function getEloquentQuery(): Builder
    {
        return SiteBlock::query()->where('type', static::$type);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            ...static::fields(),
            ...(static::withImage() ? [SpatieMediaLibraryFileUpload::make('image')->label(__('Image'))->collection('image')->image()->maxSize(5120)->imageEditor()->columnSpanFull()] : []),
            Toggle::make('is_visible')->label(__('Show on the website'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                ...(static::withImage() ? [SpatieMediaLibraryImageColumn::make('image')->label(__('Image'))->collection('image')->defaultImageUrl(null)] : []),
                TextColumn::make('title')->label(static::titleLabel())->searchable()->wrap(),
                TextColumn::make('subtitle')->label(__('Subtitle'))->limit(60)->placeholder('—')->toggleable(),
                ToggleColumn::make('is_visible')->label(__('Shown'))->disabled(fn (): bool => ! static::allowed('update')),
            ])
            ->recordActions([
                EditAction::make()->mutateRecordDataUsing(fn (array $data, SiteBlock $record): array => Translatable::fill($data, $record, self::TRANSLATED))
                    ->mutateDataUsing(fn (array $data): array => static::prepare($data)),
                DeleteAction::make(),
            ]);
    }

    protected static function titleLabel(): string
    {
        return __('Title');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data): array
    {
        $data = Translatable::clean($data, self::TRANSLATED);
        $data['type'] = static::$type;

        return $data;
    }

    public static function type(): string
    {
        return static::$type;
    }
}
