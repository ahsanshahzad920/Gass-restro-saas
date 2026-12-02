<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\PlatformResource;
use App\Models\Faq;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class FaqResource extends PlatformResource
{
    protected static ?string $model = Faq::class;

    protected static string $permissionModule = 'faqs';

    protected static array $permissionAbilities = ['view_any', 'create', 'update', 'delete'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-circle-help';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('question');
    }

    public static function getPluralModelLabel(): string
    {
        return __('FAQ');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('question')->label(__('Question'))->required()->maxLength(200)->columnSpanFull(),
            Textarea::make('answer')->label(__('Answer'))->required()->rows(4)->maxLength(2000)->columnSpanFull(),
            TextInput::make('group')->label(__('Group'))->default('general')->maxLength(48),
            TextInput::make('sort')->label(__('Order'))->numeric()->default(0),
            Toggle::make('is_visible')->label(__('Shown'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->reorderable('sort')
            ->columns([
                TextColumn::make('question')->label(__('Question'))->searchable()->limit(80),
                TextColumn::make('group')->label(__('Group')),
                IconColumn::make('is_visible')->label(__('Shown'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => FaqResource\ManageFaqs::route('/')];
    }
}
