<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Enums\ReasonType;
use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\IngredientResource\ManageIngredients;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Support\Inventory\Stock;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class IngredientResource extends RestaurantResource
{
    protected static ?string $model = Ingredient::class;

    protected static string $permission = 'ingredients';

    protected static ?string $module = 'inventory';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-wheat';

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('ingredient');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Ingredients');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
            Select::make('unit_id')->label(__('Counted in'))->relationship('unit', 'name')->required()->native(),
            Money::field('cost_minor', 'Cost per unit')->default(0),
            TextInput::make('reorder_level')->label(__('Reorder level'))->numeric()->minValue(0)->default(0)
                ->helperText(__('The bell tells you when a branch drops to this amount.')),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn ($query) => $query->with(['unit', 'levels.branch']))
            ->columns([
                TextColumn::make('name')->label(__('Ingredient'))->searchable(),
                TextColumn::make('stock')->label(__('In stock'))->listWithLineBreaks()
                    ->state(fn (Ingredient $i): array => $i->levels->map(fn ($l) => $l->branch?->name.': '.rtrim(rtrim((string) $l->quantity, '0'), '.').' '.$i->unit?->symbol)->all())
                    ->placeholder('—'),
                TextColumn::make('reorder_level')->label(__('Reorder at'))->formatStateUsing(fn ($state, Ingredient $i): string => rtrim(rtrim((string) $state, '0'), '.').' '.$i->unit?->symbol),
                TextColumn::make('low')->label(__('Low'))->badge()->color('danger')
                    ->state(fn (Ingredient $i): ?string => $i->levels->contains(fn ($l) => (float) $l->quantity <= (float) $i->reorder_level && (float) $i->reorder_level > 0) ? __('Low stock') : null),
                Money::column('cost_minor', 'Cost per unit'),
            ])
            ->filters([
                Filter::make('low')->label(__('Low stock only'))->query(fn (Builder $query) => $query->where('reorder_level', '>', 0)
                    ->whereHas('levels', fn (Builder $l) => $l->whereColumn('stock_levels.quantity', '<=', 'ingredients.reorder_level'))),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('adjust')->label(__('Change stock'))->icon('lucide-diff')
                    ->visible(fn (): bool => static::moduleOn('inventory') && (auth()->user()?->can('stock.adjust') ?? false))
                    ->schema(fn (Ingredient $i): array => [
                        Select::make('branch_id')->label(__('Branch'))->required()->native()->options(Branch::query()->where('is_active', true)->pluck('name', 'id')->all())
                            ->default(Branch::query()->where('is_default', true)->value('id')),
                        Select::make('type')->label(__('What happened'))->required()->native()->options(['waste' => __('Waste'), 'adjustment' => __('Correction'), 'count' => __('Stock count (enter the counted amount)')]),
                        TextInput::make('quantity')->label(__('Amount in :unit', ['unit' => $i->unit?->symbol]))->numeric()->required()
                            ->helperText(__('For waste enter how much was thrown away. For a correction use a minus sign to remove.')),
                        Select::make('reason_id')->label(__('Reason'))->native()->options(fn (): array => OrderResource::reasons(ReasonType::StockAdjustment)),
                    ])
                    ->action(function (Ingredient $i, array $data): void {
                        $branch = Branch::query()->findOrFail($data['branch_id']);
                        $qty = (float) $data['quantity'];
                        $current = (float) ($i->levels()->where('branch_id', $branch->id)->value('quantity') ?? 0);
                        $change = match ($data['type']) {
                            'waste' => -abs($qty),
                            'count' => $qty - $current,
                            default => $qty,
                        };
                        app(Stock::class)->move($i, $branch, round($change, 3), $data['type'], ['reason_id' => $data['reason_id'] ?? null, 'user_id' => auth()->id()], mayGoNegative: false);
                        Notification::make()->success()->title(__('Stock updated'))->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageIngredients::route('/')];
    }
}
