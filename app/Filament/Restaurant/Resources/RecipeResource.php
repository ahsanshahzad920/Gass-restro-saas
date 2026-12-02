<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\RecipeResource\ManageRecipes;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Addon;
use App\Models\MenuItem;
use App\Models\RecipeLine;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** What one product or one option uses. Completing an order deducts these amounts. */
class RecipeResource extends RestaurantResource
{
    protected static ?string $model = RecipeLine::class;

    protected static string $permission = 'ingredients';

    protected static ?string $module = 'inventory';

    protected static ?string $slug = 'recipes';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-scroll';

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('recipe line');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Recipes');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('for')->label(__('Recipe for'))->options(['product' => __('A product'), 'option' => __('An option')])->default('product')->live()->dehydrated(false)
                ->afterStateHydrated(fn (Select $c, ?RecipeLine $record) => $c->state($record?->addon_id ? 'option' : 'product')),
            Select::make('menu_item_id')->label(__('Product'))->searchable()->required(fn (Get $get): bool => $get('for') !== 'option')
                ->visible(fn (Get $get): bool => $get('for') !== 'option')
                ->options(fn (): array => MenuItem::query()->orderBy('search_name')->get()->mapWithKeys(fn (MenuItem $m) => [$m->id => $m->name])->all()),
            Select::make('addon_id')->label(__('Option'))->searchable()->required(fn (Get $get): bool => $get('for') === 'option')
                ->visible(fn (Get $get): bool => $get('for') === 'option')
                ->options(fn (): array => Addon::query()->with('addonGroup')->get()->mapWithKeys(fn (Addon $a) => [$a->id => $a->addonGroup?->name.': '.$a->name])->all()),
            Select::make('ingredient_id')->label(__('Ingredient'))->relationship('ingredient', 'name')->searchable()->preload()->required(),
            TextInput::make('quantity')->label(__('Amount per portion'))->numeric()->minValue(0.0001)->required()->helperText(__('In the ingredient\'s unit.')),
            TextInput::make('loss_percent')->label(__('Loss %'))->numeric()->minValue(0)->maxValue(100)->default(0)->helperText(__('Trimming and waste added on top.')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['menuItem', 'addon', 'ingredient.unit']))
            ->columns([
                TextColumn::make('for')->label(__('For'))->state(fn (RecipeLine $r): string => $r->menuItem->name ?? ($r->addon ? __('Option: :name', ['name' => $r->addon->name]) : '—'))->searchable(false),
                TextColumn::make('ingredient.name')->label(__('Ingredient')),
                TextColumn::make('quantity')->label(__('Amount'))->formatStateUsing(fn ($state, RecipeLine $r): string => rtrim(rtrim((string) $state, '0'), '.').' '.$r->ingredient?->unit?->symbol),
                TextColumn::make('loss_percent')->label(__('Loss'))->suffix('%'),
            ])
            ->filters([SelectFilter::make('menu_item_id')->label(__('Product'))->options(fn (): array => MenuItem::query()->whereHas('recipeLines')->get()->mapWithKeys(fn (MenuItem $m) => [$m->id => $m->name])->all())])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRecipes::route('/')];
    }
}
