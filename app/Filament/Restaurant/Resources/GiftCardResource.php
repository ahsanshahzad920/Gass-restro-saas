<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\GiftCardResource\ManageGiftCards;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\GiftCard;
use App\Support\Growth\GiftCards;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class GiftCardResource extends RestaurantResource
{
    protected static ?string $model = GiftCard::class;

    protected static string $permission = 'giftcards';

    protected static ?string $module = 'growth';

    protected static ?string $slug = 'gift-cards';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-gift';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Marketing';

    protected static ?int $navigationSort = 110;

    public static function getModelLabel(): string
    {
        return __('gift card');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Gift cards');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return array<string, string> */
    public static function statuses(): array
    {
        return ['active' => __('Active'), 'used' => __('Used up'), 'expired' => __('Expired'), 'void' => __('Void')];
    }

    public static function table(Table $table): Table
    {
        $adjust = fn (): bool => static::moduleOn('growth') && (auth()->user()?->can('giftcards.adjust') ?? false);

        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['batch', 'customer']))
            ->columns([
                TextColumn::make('code')->label(__('Code'))->searchable()->copyable()->fontFamily('mono'),
                Money::column('initial_minor', 'Issued'),
                Money::column('balance_minor', 'Balance'),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (string $state): string => static::statuses()[$state] ?? $state)
                    ->color(fn (string $state): string => ['active' => 'success', 'void' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('expires_on')->label(__('Expires'))->date(timezone: 'UTC')->placeholder(__('Never')),
                TextColumn::make('batch.name')->label(__('Batch'))->placeholder('—')->toggleable(),
                TextColumn::make('customer.name')->label(__('Customer'))->placeholder('—')->toggleable(),
            ])
            ->filters([SelectFilter::make('status')->label(__('Status'))->options(static::statuses())])
            ->recordActions([ActionGroup::make([
                Action::make('adjust')->label(__('Change balance'))->icon('lucide-diff')->visible($adjust)
                    ->schema([Money::field('amount', 'Add (use a minus sign to take off)')->minValue(null)->required(), TextInput::make('note')->label(__('Why'))->required()->maxLength(200)])
                    ->action(function (GiftCard $c, array $data): void {
                        app(GiftCards::class)->adjust($c, (int) $data['amount'], $data['note'], auth()->user());
                        Notification::make()->success()->title(__('Balance changed'))->send();
                    }),
                Action::make('void')->label(__('Void'))->icon('lucide-ban')->color('danger')->visible(fn (GiftCard $c): bool => $adjust() && $c->status !== 'void')
                    ->requiresConfirmation()
                    ->action(function (GiftCard $c): void {
                        $c->forceFill(['status' => 'void'])->save();
                        activity('giftcards')->causedBy(auth()->user())->performedOn($c)->event('giftcard.void')->log('Gift card voided');
                    }),
            ])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageGiftCards::route('/')];
    }
}
