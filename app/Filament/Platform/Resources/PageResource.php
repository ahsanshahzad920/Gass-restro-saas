<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Enums\PublishStatus;
use App\Filament\Platform\PlatformResource;
use App\Http\Controllers\LandingController;
use App\Models\Page;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Plain pages on the central site, e.g. /terms and /privacy (others at /p/{slug}), linked from the landing footer. */
class PageResource extends PlatformResource
{
    protected static ?string $model = Page::class;

    protected static string $permissionModule = 'pages';

    protected static array $permissionAbilities = ['view_any', 'create', 'update'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-file-text';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 60;

    protected static ?string $slug = 'pages';

    public static function getModelLabel(): string
    {
        return __('page');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Pages');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label(__('Title'))->required()->maxLength(160),
            TextInput::make('slug')->label(__('Link: /p/…'))->required()->alphaDash()->maxLength(96)->unique(ignoreRecord: true),
            Select::make('status')->label(__('Status'))->required()->default(PublishStatus::Draft->value)
                ->disabled(fn (): bool => ! self::allowed('legal_pages.publish'))->helperText(fn (): ?string => self::allowed('legal_pages.publish') ? null : __('Publishing needs the "Publish pages" permission.'))
                ->options([PublishStatus::Draft->value => __('Draft'), PublishStatus::Published->value => __('Published')]),
            MarkdownEditor::make('body')->label(__('Content'))->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label(__('Title'))->searchable(),
            TextColumn::make('slug')->label(__('Link'))->formatStateUsing(fn (string $state): string => (string) parse_url(LandingController::pageUrl($state), PHP_URL_PATH)),
            TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (Page $record): string => __(ucfirst($record->status->value))),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => PageResource\ManagePages::route('/')];
    }
}
