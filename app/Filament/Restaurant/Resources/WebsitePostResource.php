<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\WebsitePostResource\ManageWebsitePosts;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\SitePost;
use App\Models\SitePostCategory;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/** Website blog posts. Published when the publish date is set and has passed. */
class WebsitePostResource extends RestaurantResource
{
    protected static ?string $model = SitePost::class;

    protected static string $permission = 'website';

    protected static ?string $module = 'website';

    protected static ?string $slug = 'website/posts';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-newspaper';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 15;

    /** @var list<string> */
    public const array TRANSLATED = ['title', 'excerpt', 'body'];

    public static function getModelLabel(): string
    {
        return __('blog post');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Blog posts');
    }

    /** One rich editor per content language. */
    public static function richFields(string $name, string $label): Grid
    {
        $languages = Translatable::languages();

        return Grid::make(1)->schema(array_map(fn (string $code, int $i): RichEditor => RichEditor::make("{$name}.{$code}")
            ->label(count($languages) > 1 ? __($label).' ('.strtoupper($code).')' : __($label))
            ->toolbarButtons([['bold', 'italic', 'link'], ['h2', 'h3'], ['bulletList', 'orderedList', 'blockquote'], ['undo', 'redo']]),
            $languages, array_keys($languages)))->columnSpanFull();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Translatable::fields('title', 'Title'),
            TextInput::make('slug')->label(__('Address (slug)'))->required()->maxLength(160)->regex('/^[a-z0-9-]+$/')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('tenant_id', tenant()?->getTenantKey()))
                ->helperText(__('Lowercase letters, numbers and dashes, e.g. our-new-menu')),
            Select::make('site_post_category_id')->label(__('Category'))->options(fn () => SitePostCategory::query()->orderBy('sort')->get()->pluck('name', 'id'))->placeholder(__('None')),
            DateTimePicker::make('published_at')->label(__('Publish on'))->seconds(false)->helperText(__('Empty keeps it as a draft.')),
            Translatable::fields('excerpt', 'Short summary', textarea: true, required: false),
            static::richFields('body', 'Text'),
            SpatieMediaLibraryFileUpload::make('cover')->label(__('Cover photo'))->collection('cover')->image()->maxSize(5120)->imageEditor()->columnSpanFull(),
            Section::make(__('Search engines'))->collapsed()->columns(2)->schema([
                TextInput::make('seo.title')->label(__('Page title'))->maxLength(70),
                TextInput::make('seo.description')->label(__('Description'))->maxLength(160),
            ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('published_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('category'))
            ->columns([
                SpatieMediaLibraryImageColumn::make('cover')->label(__('Cover'))->collection('cover')->defaultImageUrl(null),
                TextColumn::make('title')->label(__('Title'))->searchable()->wrap(),
                TextColumn::make('category.name')->label(__('Category'))->placeholder('—'),
                TextColumn::make('published_at')->label(__('Published'))->dateTime()->placeholder(__('Draft'))->sortable(),
            ])
            ->recordActions([
                EditAction::make()->mutateRecordDataUsing(fn (array $data, SitePost $record): array => Translatable::fill($data, $record, self::TRANSLATED))
                    ->mutateDataUsing(fn (array $data): array => static::prepare($data)),
                DeleteAction::make(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data): array
    {
        $data = Translatable::clean($data, self::TRANSLATED);
        $data['slug'] = Str::slug((string) ($data['slug'] ?? ''));

        return $data;
    }

    public static function getPages(): array
    {
        return ['index' => ManageWebsitePosts::route('/')];
    }
}
