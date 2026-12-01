<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\WebsitePageResource\ManageWebsitePages;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\TenantPage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/**
 * Custom website pages (Terms, Privacy, Careers…) with a simple page builder: text, image and
 * call-to-action blocks, plus "show in menu" and "show in footer".
 */
class WebsitePageResource extends RestaurantResource
{
    protected static ?string $model = TenantPage::class;

    protected static string $permission = 'website';

    protected static ?string $module = 'website';

    protected static ?string $slug = 'website/pages';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-file-text';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 18;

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
        $perLanguage = fn (string $name, string $label, bool $rich = false): array => array_map(
            fn (string $code) => ($rich ? RichEditor::make("{$name}.{$code}")->toolbarButtons([['bold', 'italic', 'link'], ['h2', 'h3'], ['bulletList', 'orderedList']]) : TextInput::make("{$name}.{$code}")->maxLength(120))
                ->label(__($label).(count(Translatable::languages()) > 1 ? ' ('.strtoupper($code).')' : '')),
            Translatable::languages(),
        );

        return $schema->columns(2)->components([
            Translatable::fields('title', 'Title'),
            TextInput::make('slug')->label(__('Address (slug)'))->required()->maxLength(96)->regex('/^[a-z0-9-]+$/')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('tenant_id', tenant()?->getTenantKey()))
                ->helperText(__('Shown at /pages/your-slug')),
            Toggle::make('is_published')->label(__('Published'))->default(true),
            Toggle::make('show_in_nav')->label(__('Show in the main menu')),
            Toggle::make('show_in_footer')->label(__('Show in the footer'))->default(true),
            WebsitePostResource::richFields('body', 'Text'),
            Builder::make('blocks')->label(__('More blocks'))->columnSpanFull()->collapsible()->blocks([
                Block::make('text')->label(__('Text'))->schema($perLanguage('content', 'Text', true)),
                Block::make('image')->label(__('Image'))->schema([
                    FileUpload::make('url')->label(__('Image'))->image()->disk('public')->directory('site-pages/'.tenant()?->getTenantKey())->maxSize(5120)->required(),
                    TextInput::make('alt')->label(__('Description for screen readers'))->maxLength(160),
                ]),
                Block::make('cta')->label(__('Call to action'))->schema([
                    ...$perLanguage('heading', 'Heading'),
                    ...$perLanguage('label', 'Button text'),
                    TextInput::make('url')->label(__('Button link'))->maxLength(255)->regex('#^(/|https://)#'),
                ]),
            ]),
            Section::make(__('Search engines'))->collapsed()->columns(2)->schema([
                TextInput::make('seo.title')->label(__('Page title'))->maxLength(70),
                TextInput::make('seo.description')->label(__('Description'))->maxLength(160),
            ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('title')->label(__('Title'))->searchable(),
                TextColumn::make('slug')->label(__('Address'))->formatStateUsing(fn (string $state): string => '/pages/'.$state),
                IconColumn::make('is_published')->label(__('Published'))->boolean(),
                IconColumn::make('show_in_nav')->label(__('Menu'))->boolean(),
                IconColumn::make('show_in_footer')->label(__('Footer'))->boolean(),
            ])
            ->recordActions([
                Action::make('open')->label(__('Open'))->icon('lucide-external-link')->url(fn (TenantPage $record): string => tenant()->url('pages/'.$record->slug))->openUrlInNewTab(),
                EditAction::make()->mutateRecordDataUsing(fn (array $data, TenantPage $record): array => Translatable::fill($data, $record, ['title', 'body']))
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
        $data = Translatable::clean($data, ['title', 'body']);
        $data['slug'] = Str::slug((string) ($data['slug'] ?? ''));

        return $data;
    }

    public static function getPages(): array
    {
        return ['index' => ManageWebsitePages::route('/')];
    }
}
