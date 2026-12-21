<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\PlatformResource;
use App\Models\LandingSection;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * The landing page copy, one row per section. A section with no title and no items is hidden.
 * Pricing, templates, restaurants, testimonials, FAQ and blog take their entries from their own data;
 * here they only get their heading.
 */
class LandingSectionResource extends PlatformResource
{
    protected static ?string $model = LandingSection::class;

    protected static string $permissionModule = 'landing';

    protected static array $permissionAbilities = ['view_any', 'create', 'update'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-layout-template';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'landing';

    /** Section key => what it is. */
    public const array KEYS = [
        'hero' => 'Hero', 'integrations' => 'Works with (integrations)', 'how_it_works' => 'How it works', 'showcase' => 'Feature showcase', 'features' => 'Features', 'templates' => 'Website templates',
        'calculator' => 'Commission calculator', 'pricing' => 'Pricing', 'restaurants' => 'Featured restaurants',
        'testimonials' => 'Testimonials', 'faq' => 'FAQ', 'blog' => 'Blog', 'cta' => 'Final call to action', 'footer' => 'Footer',
        'service' => 'Service formats (Built for the way you serve)', 'flow' => 'Connected flow (One flow. Every shift.)', 'rush' => 'Built for the rush (POS)', 'explore' => 'Explore every part (tabs)',
    ];

    public static function getModelLabel(): string
    {
        return __('landing section');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Landing page');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                Select::make('key')->label(__('Section'))->required()->options(array_map('__', self::KEYS))->unique(ignoreRecord: true)->disabledOn('edit'),
                TextInput::make('sort')->label(__('Order'))->numeric()->default(0),
                Toggle::make('is_visible')->label(__('Shown'))->default(true)->inline(false),
            ]),
            Section::make(__('Text'))->columns(2)->schema([
                TextInput::make('content.eyebrow')->label(__('Small label above the title'))->maxLength(60),
                TextInput::make('content.title')->label(__('Title'))->maxLength(140),
                Textarea::make('content.subtitle')->label(__('Subtitle'))->rows(2)->maxLength(400)->columnSpanFull(),
                TextInput::make('content.cta_label')->label(__('Button text'))->maxLength(40),
                TextInput::make('content.cta_url')->label(__('Button link'))->maxLength(255)->placeholder('/signup'),
                TextInput::make('content.secondary_label')->label(__('Second button text'))->maxLength(40),
                TextInput::make('content.secondary_url')->label(__('Second button link'))->maxLength(255),
                TextInput::make('content.image')->label(__('Image (public disk path or URL)'))->maxLength(255)->columnSpanFull(),
            ]),
            Section::make(__('Items'))->description(__('Steps, features, showcase rows (one benefit per line), templates, integrations, calculator defaults (title = setting, text = value) or footer links (title = label, text = link). Screenshots are filled in by php artisan landing:capture-themes.'))->schema([
                Repeater::make('content.items')->hiddenLabel()->columns(3)->defaultItems(0)->reorderable()->collapsible()
                    ->schema([
                        TextInput::make('title')->label(__('Title'))->required()->maxLength(120),
                        Textarea::make('text')->label(__('Text'))->rows(2)->maxLength(400),
                        TextInput::make('icon')->label(__('Icon (Lucide name)'))->maxLength(40)->placeholder('utensils'),
                        TextInput::make('subtitle')->label(__('Subtitle (flow step small label)'))->maxLength(60),
                        TextInput::make('heading')->label(__('Heading (flow step / tab big headline)'))->maxLength(120),
                        Textarea::make('checks')->label(__('Checklist (one per line, max 4)'))->rows(4)->maxLength(400),
                        TextInput::make('key')->label(__('Key (theme or screenshot slot)'))->maxLength(40),
                        TextInput::make('image')->label(__('Image (public disk path or URL)'))->maxLength(255),
                        TextInput::make('image_2')->label(__('Second image / full-page screenshot'))->maxLength(255),
                        TextInput::make('url')->label(__('Link'))->maxLength(255),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('key')->label(__('Section'))->formatStateUsing(fn (string $state): string => __(self::KEYS[$state] ?? $state)),
                TextColumn::make('content.title')->label(__('Title'))->placeholder(__('Uses its own data'))->limit(60),
                IconColumn::make('is_visible')->label(__('Shown'))->boolean(),
                TextColumn::make('updated_at')->label(__('Updated'))->since(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => LandingSectionResource\ManageLandingSections::route('/')];
    }
}
