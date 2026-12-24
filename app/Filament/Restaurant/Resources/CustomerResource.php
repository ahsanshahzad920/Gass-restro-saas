<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\CustomerResource\ManageCustomers;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Customer;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTier;
use App\Models\LoyaltyTransaction;
use App\Support\Growth\Loyalty;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use UnitEnum;

class CustomerResource extends RestaurantResource
{
    protected static ?string $model = Customer::class;

    protected static string $permission = 'customers';

    protected static ?string $module = 'growth';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-contact';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Marketing';

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('customer');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Customers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(120),
            TextInput::make('email')->label(__('Email'))->email()->maxLength(255),
            TextInput::make('phone')->label(__('Phone'))->tel()->maxLength(32),
            Textarea::make('notes')->label(__('Notes'))->rows(2)->maxLength(1000)->columnSpanFull()->helperText(__('Allergies, favourite table, birthdays…')),
            Toggle::make('accepts_marketing')->label(__('Happy to receive offers')),
            Toggle::make('is_blocked')->label(__('Blocked')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_order_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(['name', 'email', 'phone'])->description(fn (Customer $c): ?string => $c->phone ?? $c->email),
                TextColumn::make('orders_count')->label(__('Orders'))->numeric()->sortable(),
                Money::column('total_spent_minor', 'Spent')->sortable(),
                TextColumn::make('points_balance')->label(__('Points'))->numeric()->sortable(),
                TextColumn::make('loyalty_tier_id')->label(__('Tier'))->badge()->placeholder('—')
                    ->formatStateUsing(fn ($state): string => (string) LoyaltyTier::query()->whereKey($state)->value('name')),
                TextColumn::make('last_order_at')->label(__('Last order'))->since()->placeholder('—')->sortable(),
            ])
            ->filters([TernaryFilter::make('accepts_marketing')->label(__('Accepts offers'))])
            ->recordActions([
                Action::make('history')->label(__('History'))->icon('lucide-history')->modalSubmitAction(false)->slideOver()
                    ->modalContent(fn (Customer $c): HtmlString => new HtmlString(view('filament.restaurant.customer-history', [
                        'customer' => $c,
                        'orders' => $c->orders()->latest('placed_at')->limit(30)->get(),
                        'points' => LoyaltyTransaction::query()->where('customer_id', $c->id)->latest()->limit(30)->get(),
                    ])->render())),
                ActionGroup::make([
                    Action::make('redeem')->label(__('Redeem a reward'))->icon('lucide-gift')
                        ->visible(fn (Customer $c): bool => static::allowed('update') && (int) $c->points_balance > 0)
                        ->schema(fn (Customer $c): array => [Select::make('reward')->label(__('Reward'))->required()->native()
                            ->options(LoyaltyReward::query()->where('is_active', true)->where('points_cost', '<=', (int) $c->points_balance)->get()->mapWithKeys(fn ($r) => [$r->id => $r->name.' · '.$r->points_cost.' '.__('points')])->all())])
                        ->action(function (Customer $c, array $data): void {
                            $gift = app(Loyalty::class)->redeemToGift($c, LoyaltyReward::query()->findOrFail($data['reward']), auth()->user());
                            Notification::make()->success()->title(__('Reward redeemed'))->body($gift->code ? __('Code: :code', ['code' => $gift->code]) : null)->send();
                        }),
                    Action::make('points')->label(__('Adjust points'))->icon('lucide-diff')
                        ->visible(fn (): bool => static::moduleOn('growth') && (auth()->user()?->can('loyalty.adjust') ?? false))
                        ->schema([
                            TextInput::make('points')->label(__('Points (use a minus sign to remove)'))->integer()->required(),
                            TextInput::make('note')->label(__('Why'))->required()->maxLength(200),
                        ])
                        ->action(function (Customer $c, array $data): void {
                            app(Loyalty::class)->adjust($c, (int) $data['points'], $data['note'], auth()->user());
                            Notification::make()->success()->title(__('Points updated'))->send();
                        }),
                    EditAction::make()->visible(fn (): bool => static::allowed('update')),
                    DeleteAction::make()->visible(fn (): bool => static::allowed('delete')),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCustomers::route('/')];
    }
}
