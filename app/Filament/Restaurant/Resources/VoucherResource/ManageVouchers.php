<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\VoucherResource;

use App\Filament\Restaurant\Resources\VoucherResource;
use App\Models\Coupon;
use App\Models\VoucherCode;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Str;

class ManageVouchers extends ManageRecords
{
    protected static string $resource = VoucherResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->modalWidth(\Filament\Support\Enums\Width::FourExtraLarge)->mutateDataUsing(fn (array $data): array => VoucherResource::prepare($data)),
            Action::make('bulk')->label(__('Generate codes'))->icon('lucide-ticket')->color('gray')
                ->visible(fn (): bool => VoucherResource::allowed('create'))
                ->schema([
                    Select::make('coupon_id')->label(__('Voucher'))->required()->native()
                        ->options(fn (): array => Coupon::query()->where('kind', 'voucher')->pluck('name', 'id')->all()),
                    TextInput::make('quantity')->label(__('How many codes'))->integer()->minValue(1)->maxValue(5000)->required()->default(50),
                    TextInput::make('prefix')->label(__('Start each code with'))->maxLength(8)->alphaNum(),
                ])
                ->action(function (array $data): void {
                    $made = 0;
                    while ($made < (int) $data['quantity']) {
                        $code = strtoupper(($data['prefix'] ?? '').Str::random(8));
                        if (! VoucherCode::query()->where('code', $code)->exists() && ! Coupon::query()->where('code', $code)->exists()) {
                            VoucherCode::query()->create(['coupon_id' => $data['coupon_id'], 'code' => $code]);
                            $made++;
                        }
                    }
                    Notification::make()->success()->title(__(':n codes made', ['n' => $made]))->send();
                }),
        ];
    }
}
