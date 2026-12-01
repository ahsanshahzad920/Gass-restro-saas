<?php

declare(strict_types=1);

use App\Enums\CouponType;
use App\Filament\Restaurant\Resources\CustomerResource\ManageCustomers;
use App\Filament\Restaurant\Resources\GiftCardResource\ManageGiftCards;
use App\Filament\Restaurant\Resources\LoyaltyProgramResource\ManageLoyaltyPrograms;
use App\Filament\Restaurant\Resources\VoucherResource\ManageVouchers;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\LoyaltyProgram;
use App\Support\Growth\GiftCards;

it('Growth: owner opens every screen, other restaurants stay hidden', function (): void {
    $other = withAllModules(restaurant('second-place'));
    $foreign = $other->run(function (): array {
        $customer = new Customer;
        $customer->forceFill(['name' => 'Their guest'])->save();

        return [
            ManageCustomers::class => [$customer],
            ManageVouchers::class => [Coupon::query()->create(['kind' => 'voucher', 'code' => 'THEIRS', 'name' => 'Theirs', 'type' => CouponType::Percentage, 'percent' => 10])],
            ManageLoyaltyPrograms::class => [LoyaltyProgram::query()->create(['name' => 'Theirs'])],
            ManageGiftCards::class => [app(GiftCards::class)->issue(1000)],
        ];
    });

    moduleSmoke(withAllModules(restaurant()), $other, ['customers', 'discounts', 'vouchers', 'promotions', 'loyalty', 'loyalty-transactions', 'gift-cards', 'gift-card-batches', 'gift-card-transactions'], $foreign);
});
