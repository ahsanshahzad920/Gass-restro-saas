<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\ProductResource\ManageProducts;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\MenuItem;
use App\Support\Branches\BusinessDay;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ProductResource extends RestaurantResource
{
    protected static ?string $model = MenuItem::class;

    protected static string $permission = 'products';

    protected static ?string $module = 'catalog';

    protected static ?string $slug = 'products';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-utensils';

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('product');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Products');
    }

    /** Sold out until the current business day ends at the main branch. */
    public static function endOfBusinessDay(): CarbonImmutable
    {
        $branch = Branch::query()->where('is_default', true)->first() ?? Branch::query()->firstOrFail();
        [$h, $m] = array_map(intval(...), explode(':', $branch->business_day_cutoff));

        return BusinessDay::of($branch)->addDay()->setTime($h, $m)->utc();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->tabs([
                Tab::make(__('Product'))->columns(3)->schema([
                    Translatable::fields('name', 'Name'),
                    Translatable::fields('description', 'Description', textarea: true, required: false),
                    Select::make('menu_category_id')->label(__('Category'))->relationship('menuCategory', 'name')->required()->native(),
                    TextInput::make('sku')->label(__('SKU'))->maxLength(64),
                    Select::make('kitchen_station')->label(__('Kitchen station'))
                        ->options(fn (): array => static::stationOptions())
                        ->native(false)->searchable()
                        ->createOptionForm([TextInput::make('station')->label(__('New station'))->required()->maxLength(32)])
                        ->createOptionUsing(fn (array $data): string => mb_strtolower(trim((string) ($data['station'] ?? ''))))
                        ->helperText(__('Where the kitchen screen routes this item. Leave blank for Unassigned.')),
                    SpatieMediaLibraryFileUpload::make('photo')->label(__('Photo'))->collection('photo')->image()->maxSize(5120)->imageEditor()->columnSpanFull(),
                ]),
                Tab::make(__('Price and tax'))->columns(3)->schema([
                    Money::field('price_minor', 'Price')->required()->live(onBlur: true),
                    Money::field('compare_at_minor', 'Was'),
                    // Warn if the cost is at or above the price — selling at a loss.
                    Money::field('cost_minor', 'Cost')->live(onBlur: true)
                        ->helperText(function (\Filament\Schemas\Components\Utilities\Get $get): ?string {
                            $price = Money::toMinor((string) $get('price_minor'));
                            $cost = Money::toMinor((string) $get('cost_minor'));
                            if ($cost > 0 && $price > 0 && $cost >= $price) {
                                return __('You lose :amount per sale.', ['amount' => Money::format($cost - $price)]);
                            }

                            return null;
                        }),
                    // Default to the restaurant's default tax (e.g. GST), not "No tax".
                    Select::make('tax_id')->label(__('Tax'))->relationship('tax', 'name', fn (Builder $query) => $query->where('is_active', true))->native()
                        ->default(fn () => \App\Models\Tax::query()->where('is_active', true)->where('is_default', true)->value('id'))
                        ->placeholder(__('No tax')),
                    TextInput::make('prep_minutes')->label(__('Preparation minutes'))->integer()->minValue(0),
                    Toggle::make('is_active')->label(__('On sale'))->default(true),
                    Toggle::make('is_featured')->label(__('Featured')),
                    Toggle::make('is_set_meal')->label(__('Set meal (Flexible prices band)')),
                ]),
                Tab::make(__('Website extras'))->columns(3)->schema([
                    Select::make('spice_level')->label(__('Spice level'))->options([0 => __('Not spicy'), 1 => __('Mild'), 2 => __('Medium'), 3 => __('Hot')])->default(0)->selectablePlaceholder(false),
                    Select::make('is_veg')->label(__('Veg or non-veg'))->options([1 => __('Vegetarian'), 0 => __('Non-vegetarian')])->placeholder(__('Not shown')),
                    TextInput::make('serves')->label(__('Serves (people)'))->integer()->minValue(1)->maxValue(50),
                    Toggle::make('is_halal')->label(__('Show a Halal badge')),
                    // The one badge on the dish card's photo; automatic = Bestseller from real orders, New for recent dishes.
                    Select::make('badge')->label(__('Card badge'))->options(['bestseller' => __('Bestseller'), 'new' => __('New'), 'chef' => __('Chef’s pick'), 'none' => __('No badge')])->placeholder(__('Automatic')),
                    CheckboxList::make('dietaryTags')->label(__('Dietary'))->relationship('dietaryTags', 'name', fn ($query) => $query->orderBy('id'))
                        ->getOptionLabelFromRecordUsing(fn ($record): string => (string) $record->name)->columns(1),
                    CheckboxList::make('allergens')->label(__('Allergens'))->relationship('allergens', 'name', fn ($query) => $query->orderBy('id'))
                        ->getOptionLabelFromRecordUsing(fn ($record): string => (string) $record->name)->columns(2)->columnSpan(2),
                    FileUpload::make('model_glb')->label(__('3D model (.glb, optional)'))->disk('public')->directory(fn () => 'models/'.tenant()?->getTenantKey())
                        ->acceptedFileTypes(['model/gltf-binary', 'application/octet-stream'])->maxSize(5120)->helperText(__('Shown in the dish popup with rotate and AR on phones. Max 5 MB.'))->columnSpanFull(),
                    TextInput::make('contains_note')->label(__('Contains note'))->placeholder(__('e.g. Contains nuts and dairy'))->maxLength(160)->columnSpan(2),
                ]),
                Tab::make(__('Sizes and options'))->schema([
                    Repeater::make('variations')->label(__('Sizes'))->relationship('variations')->orderColumn('sort')->columns(3)->defaultItems(0)
                        ->mutateRelationshipDataBeforeFillUsing(fn (array $data): array => [...$data, 'name' => is_array($data['name'] ?? null) ? $data['name'] : json_decode((string) ($data['name'] ?? '{}'), true)])
                        ->schema([
                            Translatable::fields('name', 'Size'),
                            Money::field('price_minor', 'Price')->required(),
                            Toggle::make('is_default')->label(__('Default')),
                            Toggle::make('is_active')->label(__('Available'))->default(true),
                        ]),
                    CheckboxList::make('addonGroups')->label(__('Option groups'))->relationship('addonGroups', 'name')->columns(2),
                ]),
                Tab::make(__('Branches'))->schema([
                    CheckboxList::make('branches')->label(__('Sold only at'))->relationship('branches', 'name')
                        ->helperText(__('None ticked means every branch.')),
                ]),
            ]),
        ]);
    }

    /**
     * Distinct kitchen stations in use (lowercase ids), for the product form.
     *
     * @return array<string, string>
     */
    public static function stationOptions(): array
    {
        return MenuItem::query()->whereNotNull('kitchen_station')->distinct()->pluck('kitchen_station')
            ->merge(\App\Models\OrderItem::query()->whereNotNull('kitchen_station')->distinct()->pluck('kitchen_station'))
            ->map(fn ($s): string => mb_strtolower(trim((string) $s)))->filter()->unique()->sort()->values()
            ->mapWithKeys(fn (string $s): array => [$s => \Illuminate\Support\Str::ucfirst($s)])->all();
    }

    /**
     * Worst stock state across a product's recipe ingredients: 'out' (any at or below zero — selling it
     * oversells), 'low' (any at or below its reorder level), or null (no recipe, or all healthy).
     */
    public static function recipeStockState(MenuItem $item): ?string
    {
        if ($item->recipeLines->isEmpty()) {
            return null;
        }

        $worst = null;
        foreach ($item->recipeLines as $line) {
            $ingredient = $line->ingredient;
            $min = $ingredient?->levels->min('quantity');
            if ($ingredient === null || $min === null) {
                continue;
            }
            if ((float) $min <= 0) {
                return 'out';
            }
            if ((float) $ingredient->reorder_level > 0 && (float) $min <= (float) $ingredient->reorder_level) {
                $worst = 'low';
            }
        }

        return $worst;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->modifyQueryUsing(function ($query) {
                $with = ['menuCategory', 'tax', 'media'];
                if (static::moduleOn('inventory')) {
                    $with[] = 'recipeLines.ingredient.levels'; // for the recipe-stock flag
                }

                return $query->with($with);
            })
            ->columns([
                SpatieMediaLibraryImageColumn::make('photo')->label(__('Photo'))->collection('photo')->circular(),
                TextColumn::make('name')->label(__('Name'))->searchable(query: fn ($query, string $search) => $query->where('search_name', 'like', '%'.mb_strtolower($search).'%')),
                TextColumn::make('menuCategory.name')->label(__('Category'))->badge()->color('gray'),
                // Flags products with no kitchen station: their tickets show as "Unassigned" on the KDS.
                TextColumn::make('kitchen_station')->label(__('Station'))->badge()
                    ->formatStateUsing(fn (?string $state): string => $state ? \Illuminate\Support\Str::ucfirst($state) : __('Unassigned'))
                    ->color(fn (?string $state): string => $state ? 'gray' : 'warning')
                    ->tooltip(fn (?string $state): ?string => $state ? null : __('No kitchen station — tickets show this item as Unassigned.')),
                // Flags products whose recipe leans on a depleted ingredient, so the kitchen knows before service.
                TextColumn::make('recipe_stock')->label(__('Ingredients'))->badge()->placeholder('—')
                    ->visible(fn (): bool => static::moduleOn('inventory'))
                    ->state(fn (MenuItem $r): ?string => static::recipeStockState($r))
                    ->color(fn (?string $state): string => match ($state) {
                        'out' => 'danger', 'low' => 'warning', default => 'gray',
                    })
                    ->formatStateUsing(fn (?string $state): ?string => match ($state) {
                        'out' => __('Out of stock'), 'low' => __('Low'), default => null,
                    })
                    ->tooltip(fn (?string $state): ?string => match ($state) {
                        'out' => __('A recipe ingredient has run out — selling this drives stock negative.'),
                        'low' => __('A recipe ingredient is at or below its reorder level.'),
                        default => null,
                    }),
                Money::column('price_minor', 'Price'),
                TextColumn::make('tax.name')->label(__('Tax'))->placeholder('—'),
                IconColumn::make('sold_out')->label(__('Sold out'))->boolean()
                    ->state(fn (MenuItem $r): bool => $r->sold_out_until !== null && $r->sold_out_until->isFuture()),
                ToggleColumn::make('is_active')->label(__('On sale'))->disabled(fn (): bool => ! static::allowed('update')),
            ])
            ->filters([
                SelectFilter::make('menu_category_id')->label(__('Category'))->relationship('menuCategory', 'name'),
                TernaryFilter::make('is_active')->label(__('On sale')),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('soldOut')
                    ->label(fn (MenuItem $r): string => $r->sold_out_until?->isFuture() ? __('Back on sale') : __('Sold out today'))
                    ->icon('lucide-ban')->color('warning')
                    ->visible(fn (): bool => static::allowed('soldout'))
                    ->action(function (MenuItem $r): void {
                        $r->forceFill(['sold_out_until' => $r->sold_out_until?->isFuture() ? null : static::endOfBusinessDay()])->save();
                        activity('menus')->causedBy(auth()->user())->performedOn($r)->event('product.sold_out')->withProperties(['until' => $r->sold_out_until?->toIso8601String()])->log('Sold out changed');
                        Notification::make()->success()->title(__('Saved'))->send();
                    }),
                EditAction::make()->visible(fn (): bool => static::allowed('update'))->slideOver()->mutateRecordDataUsing(fn (array $data, MenuItem $record): array => Translatable::fill($data, $record, ['name', 'description']))
                    ->mutateDataUsing(fn (array $data): array => Translatable::clean($data, ['name', 'description'])),
                DeleteAction::make()->visible(fn (): bool => static::allowed('delete')),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageProducts::route('/')];
    }
}
