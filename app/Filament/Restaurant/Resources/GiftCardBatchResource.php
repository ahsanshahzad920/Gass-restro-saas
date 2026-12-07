<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\GiftCardBatchResource\ManageGiftCardBatches;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\GiftCardBatch;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Many gift cards at once, for a corporate order or a promotion. Saving issues the cards. */
class GiftCardBatchResource extends RestaurantResource
{
    protected static ?string $model = GiftCardBatch::class;

    protected static string $permission = 'giftcards';

    protected static ?string $module = 'growth';

    protected static ?string $slug = 'gift-card-batches';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-boxes';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Marketing';

    protected static ?int $navigationSort = 120;

    public static function getModelLabel(): string
    {
        return __('gift card batch');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Gift card batches');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96)->placeholder(__('Office party, December')),
            TextInput::make('prefix')->label(__('Code prefix'))->maxLength(8)->alphaNum(),
            TextInput::make('quantity')->label(__('How many cards'))->integer()->minValue(1)->maxValue(1000)->required(),
            Money::field('value_minor', 'Value of each')->required(),
            DatePicker::make('expires_on')->label(__('Expires')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->withCount('cards')->withSum('cards', 'balance_minor'))
            ->columns([
                TextColumn::make('name')->label(__('Batch')),
                TextColumn::make('cards_count')->label(__('Cards'))->numeric(),
                Money::column('value_minor', 'Value of each'),
                Money::column('cards_sum_balance_minor', 'Still unspent'),
                TextColumn::make('expires_on')->label(__('Expires'))->date(timezone: 'UTC')->placeholder(__('Never')),
                TextColumn::make('created_at')->label(__('Made'))->date(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageGiftCardBatches::route('/')];
    }
}
