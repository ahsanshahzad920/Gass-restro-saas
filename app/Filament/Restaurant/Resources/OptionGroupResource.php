<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\OptionGroupResource\ManageOptionGroups;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\AddonGroup;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Modifier groups such as "Spice level" or "Add a side". Required when at least one choice is needed. */
class OptionGroupResource extends RestaurantResource
{
    protected static ?string $model = AddonGroup::class;

    protected static string $permission = 'options';

    protected static ?string $module = 'catalog';

    protected static ?string $slug = 'options';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-list-checks';

    protected static string|UnitEnum|null $navigationGroup = 'Menu & Catalog';

    protected static ?int $navigationSort = 4;

    public static function getModelLabel(): string
    {
        return __('option group');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Options');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Translatable::fields('name', 'Name shown to guests'),
            TextInput::make('internal_name')->label(__('Internal name'))->maxLength(80),
            TextInput::make('min_select')->label(__('Choose at least'))->integer()->minValue(0)->default(0)->required()
                ->helperText(__('0 makes the group optional.')),
            TextInput::make('max_select')->label(__('Choose at most'))->integer()->minValue(1)->default(1)->required()->gte('min_select'),
            Toggle::make('is_active')->label(__('Active'))->default(true),
            Repeater::make('addons')->label(__('Choices'))->relationship('addons')->orderColumn('sort')->columnSpanFull()->columns(3)->minItems(1)
                ->mutateRelationshipDataBeforeFillUsing(fn (array $data): array => [...$data, 'name' => is_array($data['name'] ?? null) ? $data['name'] : json_decode((string) ($data['name'] ?? '{}'), true)])
                ->schema([
                    Translatable::fields('name', 'Choice'),
                    Money::field('price_minor', 'Extra price')->default(0)->required(),
                    TextInput::make('max_quantity')->label(__('Up to'))->integer()->minValue(1)->default(1)->required(),
                    Toggle::make('is_active')->label(__('Available'))->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['addons', 'menuItems']))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->description(fn (AddonGroup $r): ?string => $r->internal_name),
                TextColumn::make('rule')->label(__('Rule'))->state(fn (AddonGroup $r): string => $r->min_select > 0
                    ? __('Required, :min to :max', ['min' => $r->min_select, 'max' => $r->max_select])
                    : __('Optional, up to :max', ['max' => $r->max_select])),
                TextColumn::make('addons_count')->label(__('Choices'))->numeric(),
                TextColumn::make('menu_items_count')->label(__('Products'))->numeric(),
                ToggleColumn::make('is_active')->label(__('Active'))->disabled(fn (): bool => ! static::allowed('update')),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([
                EditAction::make()->mutateRecordDataUsing(fn (array $data, AddonGroup $record): array => Translatable::fill($data, $record, ['name'])),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageOptionGroups::route('/')];
    }
}
