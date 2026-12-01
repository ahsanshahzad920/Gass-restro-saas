<?php

declare(strict_types=1);

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Pages\Localization;
use App\Models\Branch;
use App\Models\Order;
use App\Support\Money\CurrencyStyle;
use Livewire\Livewire;

it('Currency: formats with the restaurant style and locks the currency after the first order', function (): void {
    $tenant = restaurant();
    inPanel($tenant);

    Livewire::test(Localization::class)->set('data.currency', 'PKR')->set('data.money_decimals', '0')->call('save')->assertHasNoErrors();
    expect($tenant->fresh()->currency_code)->toBe('PKR')->and(Money::format(145000))->toBe('Rs 1,450');

    Order::factory()->create(['branch_id' => Branch::query()->value('id')]);
    Livewire::test(Localization::class)->assertFormFieldIsDisabled('currency')->assertSee('Locked: this restaurant already has orders');
    Livewire::test(Localization::class)->set('data.currency', 'USD')->call('save');
    expect($tenant->fresh()->currency_code)->toBe('PKR');
});

it('Currency: picks the currency of a country, otherwise USD', function (): void {
    expect(CurrencyStyle::forCountry('AU'))->toBe('AUD')->and(CurrencyStyle::forCountry('pk'))->toBe('PKR')
        ->and(CurrencyStyle::forCountry('FR'))->toBe('USD')->and(CurrencyStyle::forCountry(null))->toBe('USD');
});
