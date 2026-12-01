<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\GiftCardResource;

use App\Filament\Restaurant\Concerns\ExportsFromHeader;
use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\GiftCardResource;
use App\Models\Customer;
use App\Models\GiftCard;
use App\Support\Growth\GiftCards;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageGiftCards extends ManageRecords
{
    use ExportsFromHeader;

    protected static string $resource = GiftCardResource::class;

    public function liability(): int
    {
        return (int) GiftCard::query()->where('status', 'active')->sum('balance_minor');
    }

    public function getSubheading(): string
    {
        return __('Unspent balances (liability): :amount', ['amount' => Money::format($this->liability())]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('issue')->label(__('Sell a gift card'))->icon('lucide-gift')
                ->visible(fn (): bool => GiftCardResource::allowed('create'))
                ->schema([
                    Money::field('value', 'Value')->required(),
                    DatePicker::make('expires_on')->label(__('Expires'))->default(now()->addYears(3)->toDateString()),
                    Select::make('customer_id')->label(__('Customer'))->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => Customer::query()->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")->limit(20)->pluck('name', 'id')->all()),
                ])
                ->action(function (array $data): void {
                    $card = app(GiftCards::class)->issue((int) $data['value'], $data['expires_on'] ?? null, isset($data['customer_id']) ? (int) $data['customer_id'] : null, by: auth()->user());
                    Notification::make()->success()->title(__('Gift card :code', ['code' => $card->code]))->body(__('Take payment for it at the till.'))->persistent()->send();
                }),
            ...$this->exportActions('giftcards'),
        ];
    }
}
