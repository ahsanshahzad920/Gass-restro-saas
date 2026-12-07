<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\PurchaseResource\ManagePurchases;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Support\Inventory\Stock;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Purchase orders: draft, ordered, received. Receiving adds stock and sets each ingredient's cost. */
class PurchaseResource extends RestaurantResource
{
    protected static ?string $model = Purchase::class;

    protected static string $permission = 'purchases';

    protected static ?string $module = 'inventory';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-shopping-cart';

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 50;

    public static function getModelLabel(): string
    {
        return __('purchase');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Purchases');
    }

    /** @return array<string, string> */
    public static function statuses(): array
    {
        return ['draft' => __('Draft'), 'ordered' => __('Ordered'), 'received' => __('Received'), 'cancelled' => __('Cancelled')];
    }

    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && $record instanceof Purchase && in_array($record->status, ['draft', 'ordered'], true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Select::make('supplier_id')->label(__('Supplier'))->relationship('supplier', 'name', fn (Builder $query) => $query->where('is_active', true))->required()->native(),
            FloorResource::branchField(),
            TextInput::make('reference')->label(__('Supplier reference'))->maxLength(32),
            DatePicker::make('expected_on')->label(__('Expected on')),
            Textarea::make('notes')->label(__('Notes'))->rows(1)->maxLength(500)->columnSpan(2),
            Repeater::make('lines')->label(__('Lines'))->relationship('lines')->columnSpanFull()->columns(3)->minItems(1)->schema([
                Select::make('ingredient_id')->label(__('Ingredient'))->options(fn (): array => Ingredient::query()->with('unit')->orderBy('name')->get()->mapWithKeys(fn ($i) => [$i->id => $i->name.' ('.$i->unit?->symbol.')'])->all())->required()->searchable(),
                TextInput::make('quantity')->label(__('Quantity'))->numeric()->minValue(0.001)->required(),
                Money::field('unit_cost_minor', 'Cost per unit')->required(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['supplier', 'branch'])->withCount('lines'))
            ->columns([
                TextColumn::make('id')->label('#')->prefix('PO-'),
                TextColumn::make('supplier.name')->label(__('Supplier'))->searchable(),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (string $state): string => static::statuses()[$state] ?? $state)
                    ->color(fn (string $state): string => ['received' => 'success', 'cancelled' => 'danger', 'ordered' => 'info'][$state] ?? 'gray'),
                TextColumn::make('lines_count')->label(__('Lines'))->numeric(),
                Money::column('total_minor', 'Total'),
                TextColumn::make('expected_on')->label(__('Expected'))->date(timezone: 'UTC')->placeholder('—'),
                TextColumn::make('received_at')->label(__('Received'))->dateTime()->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->label(__('Status'))->options(static::statuses())])
            ->recordActions([
                Action::make('ordered')->label(__('Mark ordered'))->icon('lucide-send')
                    ->visible(fn (Purchase $r): bool => $r->status === 'draft' && static::allowed('update'))
                    ->action(fn (Purchase $r) => $r->forceFill(['status' => 'ordered'])->save()),
                Action::make('receive')->label(__('Receive'))->icon('lucide-package-check')->color('success')
                    ->visible(fn (Purchase $r): bool => in_array($r->status, ['draft', 'ordered'], true) && static::allowed('receive'))
                    ->requiresConfirmation()->modalDescription(__('Adds every line to stock at this branch and sets each ingredient\'s cost to the price paid.'))
                    ->action(function (Purchase $r): void {
                        static::receive($r);
                        Notification::make()->success()->title(__('Received into stock'))->send();
                    }),
                Action::make('cancel')->label(__('Cancel'))->icon('lucide-x-circle')->color('danger')
                    ->visible(fn (Purchase $r): bool => in_array($r->status, ['draft', 'ordered'], true) && static::allowed('update'))
                    ->requiresConfirmation()->action(fn (Purchase $r) => $r->forceFill(['status' => 'cancelled'])->save()),
                EditAction::make()->after(fn (Purchase $r) => static::total($r)),
                DeleteAction::make()->visible(fn (Purchase $r): bool => $r->status === 'draft' && static::allowed('delete')),
            ]);
    }

    public static function total(Purchase $purchase): void
    {
        $purchase->forceFill(['total_minor' => (int) round($purchase->lines()->get()->sum(fn ($l) => (float) $l->quantity * $l->unit_cost_minor))])->save();
    }

    public static function receive(Purchase $purchase): void
    {
        DB::transaction(function () use ($purchase): void {
            $purchase = Purchase::query()->with(['lines.ingredient', 'branch'])->lockForUpdate()->findOrFail($purchase->id);

            if (! in_array($purchase->status, ['draft', 'ordered'], true) || $purchase->branch === null) {
                throw ValidationException::withMessages(['status' => __('This purchase was already received or cancelled.')]);
            }

            foreach ($purchase->lines as $line) {
                if ($line->ingredient === null) {
                    continue;
                }
                app(Stock::class)->move($line->ingredient, $purchase->branch, (float) $line->quantity, 'purchase', ['purchase_id' => $purchase->id, 'unit_cost_minor' => $line->unit_cost_minor, 'user_id' => auth()->id()]);
                $line->ingredient->forceFill(['cost_minor' => $line->unit_cost_minor])->save();
            }

            $purchase->forceFill(['status' => 'received', 'received_at' => now()])->save();
            static::total($purchase);
        });
    }

    public static function getPages(): array
    {
        return ['index' => ManagePurchases::route('/')];
    }
}
