<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\StockTransferResource\ManageStockTransfers;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\StockTransfer;
use App\Support\Inventory\Stock;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Stock moving between branches: draft, then sent (leaves the source), then received (arrives). */
class StockTransferResource extends RestaurantResource
{
    protected static ?string $model = StockTransfer::class;

    protected static string $permission = 'transfers';

    protected static ?string $module = 'inventory';

    protected static ?string $slug = 'stock-transfers';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-arrow-right-left';

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 60;

    public static function getModelLabel(): string
    {
        return __('stock transfer');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Stock transfers');
    }

    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && $record instanceof StockTransfer && $record->status === 'draft';
    }

    public static function form(Schema $schema): Schema
    {
        $branches = fn (): array => Branch::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();

        return $schema->columns(2)->components([
            Select::make('from_branch_id')->label(__('From'))->options($branches)->required()->native(),
            Select::make('to_branch_id')->label(__('To'))->options($branches)->required()->native()->different('from_branch_id'),
            Textarea::make('notes')->label(__('Notes'))->rows(1)->maxLength(500)->columnSpanFull(),
            Repeater::make('lines')->label(__('Lines'))->relationship('lines')->columnSpanFull()->columns(2)->minItems(1)->schema([
                Select::make('ingredient_id')->label(__('Ingredient'))->required()->searchable()
                    ->options(fn (): array => Ingredient::query()->with('unit')->orderBy('name')->get()->mapWithKeys(fn ($i) => [$i->id => $i->name.' ('.$i->unit?->symbol.')'])->all()),
                TextInput::make('quantity')->label(__('Quantity'))->numeric()->minValue(0.001)->required(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['fromBranch', 'toBranch'])->withCount('lines'))
            ->columns([
                TextColumn::make('id')->label('#')->prefix('TR-'),
                TextColumn::make('fromBranch.name')->label(__('From')),
                TextColumn::make('toBranch.name')->label(__('To')),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (string $state): string => ['draft' => __('Draft'), 'sent' => __('Sent'), 'received' => __('Received'), 'cancelled' => __('Cancelled')][$state] ?? $state)
                    ->color(fn (string $state): string => ['received' => 'success', 'sent' => 'info', 'cancelled' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('lines_count')->label(__('Lines'))->numeric(),
                TextColumn::make('sent_at')->label(__('Sent'))->dateTime()->placeholder('—'),
                TextColumn::make('received_at')->label(__('Received'))->dateTime()->placeholder('—'),
            ])
            ->recordActions([
                Action::make('send')->label(__('Send'))->icon('lucide-send')
                    ->visible(fn (StockTransfer $r): bool => $r->status === 'draft' && static::allowed('receive'))
                    ->requiresConfirmation()->modalDescription(__('Takes the stock out of the sending branch now.'))
                    ->action(fn (StockTransfer $r) => static::step($r, 'draft', 'sent')),
                Action::make('receive')->label(__('Receive'))->icon('lucide-package-check')->color('success')
                    ->visible(fn (StockTransfer $r): bool => $r->status === 'sent' && static::allowed('receive'))
                    ->requiresConfirmation()->modalDescription(__('Adds the stock to the receiving branch.'))
                    ->action(fn (StockTransfer $r) => static::step($r, 'sent', 'received')),
                EditAction::make(),
                DeleteAction::make()->visible(fn (StockTransfer $r): bool => $r->status === 'draft' && static::allowed('delete')),
            ]);
    }

    public static function step(StockTransfer $transfer, string $from, string $to): void
    {
        DB::transaction(function () use ($transfer, $from, $to): void {
            $transfer = StockTransfer::query()->with(['lines.ingredient', 'fromBranch', 'toBranch'])->lockForUpdate()->findOrFail($transfer->id);

            if ($transfer->status !== $from || $transfer->fromBranch === null || $transfer->toBranch === null) {
                throw ValidationException::withMessages(['status' => __('This transfer has already moved on.')]);
            }

            foreach ($transfer->lines as $line) {
                if ($line->ingredient === null) {
                    continue;
                }
                $to === 'sent'
                    ? app(Stock::class)->move($line->ingredient, $transfer->fromBranch, -(float) $line->quantity, 'transfer_out', ['stock_transfer_id' => $transfer->id, 'user_id' => auth()->id()], mayGoNegative: false)
                    : app(Stock::class)->move($line->ingredient, $transfer->toBranch, (float) $line->quantity, 'transfer_in', ['stock_transfer_id' => $transfer->id, 'user_id' => auth()->id()]);
            }

            $transfer->forceFill(['status' => $to, $to === 'sent' ? 'sent_at' : 'received_at' => now()])->save();
        });

        Notification::make()->success()->title($to === 'sent' ? __('Transfer sent') : __('Transfer received'))->send();
    }

    public static function getPages(): array
    {
        return ['index' => ManageStockTransfers::route('/')];
    }
}
