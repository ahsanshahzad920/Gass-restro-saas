<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\PlatformResource;
use App\Models\Tenant;
use App\Models\Testimonial;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Real quotes from restaurant owners, with their permission. Hidden until switched on. */
class TestimonialResource extends PlatformResource
{
    protected static ?string $model = Testimonial::class;

    protected static string $permissionModule = 'testimonials';

    protected static array $permissionAbilities = ['view_any', 'create', 'update', 'delete'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-quote';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 40;

    public static function getModelLabel(): string
    {
        return __('testimonial');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Testimonials');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('author_name')->label(__('Name'))->required()->maxLength(120),
            TextInput::make('author_role')->label(__('Role and restaurant'))->maxLength(120),
            Select::make('tenant_id')->label(__('Restaurant on the platform'))->searchable()
                ->options(fn (): array => Tenant::query()->orderBy('name')->pluck('name', 'id')->all()),
            TextInput::make('rating')->label(__('Stars'))->numeric()->minValue(1)->maxValue(5),
            Textarea::make('quote')->label(__('Quote'))->required()->rows(3)->maxLength(600)->columnSpanFull(),
            SpatieMediaLibraryFileUpload::make('photo')->label(__('Photo'))->collection('photo')->image()->avatar()->maxSize(2048),
            TextInput::make('sort')->label(__('Order'))->numeric()->default(0),
            Toggle::make('is_visible')->label(__('Shown (I have permission to publish this)')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->reorderable('sort')
            ->columns([
                TextColumn::make('author_name')->label(__('Name'))->description(fn (Testimonial $record): ?string => $record->author_role),
                TextColumn::make('quote')->label(__('Quote'))->limit(80),
                IconColumn::make('is_visible')->label(__('Shown'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => TestimonialResource\ManageTestimonials::route('/')];
    }
}
