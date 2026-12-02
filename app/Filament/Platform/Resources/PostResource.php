<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Enums\PublishStatus;
use App\Filament\Platform\PlatformResource;
use App\Models\Post;
use App\Models\PostCategory;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

/** The platform blog (/blog), shown on the landing page once at least one post is published. */
class PostResource extends PlatformResource
{
    protected static ?string $model = Post::class;

    protected static string $permissionModule = 'posts';

    protected static array $permissionAbilities = ['view_any', 'create', 'update', 'delete'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-newspaper';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 50;

    public static function getModelLabel(): string
    {
        return __('post');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Blog');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('title')->label(__('Title'))->required()->maxLength(160)->live(onBlur: true)
                    ->afterStateUpdated(fn (?string $state, Set $set, ?Post $record) => $record === null ? $set('slug', Str::slug((string) $state)) : null),
                TextInput::make('slug')->label(__('Link'))->required()->alphaDash()->maxLength(160)->unique(ignoreRecord: true),
                Select::make('post_category_id')->label(__('Category'))->options(fn (): array => PostCategory::query()->orderBy('sort')->pluck('name', 'id')->all()),
                Select::make('status')->label(__('Status'))->required()->default(PublishStatus::Draft->value)
                    ->disabled(fn (): bool => ! self::allowed('legal_pages.publish'))
                    ->options([PublishStatus::Draft->value => __('Draft'), PublishStatus::Published->value => __('Published')]),
                DateTimePicker::make('published_at')->label(__('Publish date'))->default(now()),
                SpatieMediaLibraryFileUpload::make('cover')->label(__('Cover photo'))->collection('cover')->image()->maxSize(4096),
                Textarea::make('excerpt')->label(__('Summary'))->rows(2)->maxLength(300)->columnSpanFull(),
                MarkdownEditor::make('body')->label(__('Article'))->required()->columnSpanFull(),
                TextInput::make('seo.description')->label(__('Search description'))->maxLength(160)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('published_at', 'desc')
            ->columns([
                TextColumn::make('title')->label(__('Title'))->searchable()->limit(70),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (Post $record): string => __(ucfirst($record->status->value))),
                TextColumn::make('published_at')->label(__('Published'))->date()->sortable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => PostResource\ManagePosts::route('/')];
    }
}
