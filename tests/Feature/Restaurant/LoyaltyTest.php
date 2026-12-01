<?php

declare(strict_types=1);

use App\Filament\Restaurant\Resources\LoyaltyGiftResource\ManageLoyaltyGiftResource;
use App\Filament\Restaurant\Resources\LoyaltyRewardResource\ManageLoyaltyRewardResource;
use App\Models\Customer;
use App\Models\LoyaltyGift;
use App\Models\LoyaltyProgram;
use App\Models\User;
use App\Support\Growth\Loyalty;

it('Loyalty: owner opens every loyalty screen, others get 404, a reward becomes a gift', function (): void {
    $other = withAllModules(restaurant('second-place'));
    $foreign = $other->run(function () use ($other): array {
        $program = LoyaltyProgram::query()->create(['name' => 'Theirs', 'points_per_unit' => 1]);
        $reward = $program->rewards()->create(['name' => 'Their reward', 'type' => 'amount', 'value' => 500, 'points_cost' => 10, 'validity_days' => 30]);
        $customer = new Customer;
        $customer->forceFill(['name' => 'Their guest'])->save();
        app(Loyalty::class)->adjust($customer, 50, 'Test', User::query()->findOrFail($other->owner_id));
        $gift = app(Loyalty::class)->redeemToGift($customer->fresh(), $reward);

        expect($gift->status)->toBe('available')->and($gift->valid_until)->not->toBeNull()
            ->and($customer->fresh()->points_balance)->toBe(40);

        return [ManageLoyaltyRewardResource::class => [$reward], ManageLoyaltyGiftResource::class => [$gift]];
    });

    moduleSmoke(withAllModules(restaurant()), $other, ['loyalty', 'loyalty-tiers', 'loyalty-rewards', 'loyalty-promotions', 'loyalty-gifts', 'loyalty-transactions'], $foreign);
    expect($other->run(fn () => LoyaltyGift::query()->count()))->toBe(1);
});
