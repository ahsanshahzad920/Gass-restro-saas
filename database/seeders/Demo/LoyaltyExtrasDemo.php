<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\Customer;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyPromotion;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTier;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Support\Growth\Loyalty;

/** Loyalty promotions, every kind of reward, and a few redeemed gifts. */
final class LoyaltyExtrasDemo
{
    public static function run(): void
    {
        $program = LoyaltyProgram::query()->first();
        if ($program === null || LoyaltyPromotion::query()->exists()) {
            return;
        }

        $drinks = MenuCategory::query()->get()->first(fn ($c) => $c->getTranslation('name', 'en') === 'Drinks');
        $program->promotions()->createMany([
            ['name' => 'Double points weekends', 'type' => 'multiplier', 'value' => 2, 'is_active' => true],
            ['name' => 'Welcome bonus', 'type' => 'new_member', 'value' => 50, 'is_active' => true],
            ['name' => 'Triple points on drinks', 'type' => 'category_boost', 'value' => 3, 'menu_category_id' => $drinks?->id, 'is_active' => true, 'ends_at' => now()->addMonth()],
            ['name' => 'Ten bonus points per visit', 'type' => 'bonus_points', 'value' => 10, 'is_active' => false],
        ]);

        LoyaltyReward::query()->update(['validity_days' => 60]);
        $puff = MenuItem::query()->get()->first(fn ($m) => $m->getTranslation('name', 'en') === 'Puff-puff');
        $sapling = LoyaltyTier::query()->where('name', 'Sapling')->first();
        $program->rewards()->createMany([
            ['name' => 'Free puff-puff', 'type' => 'free_item', 'menu_item_id' => $puff?->id, 'points_cost' => 120, 'validity_days' => 30, 'is_active' => true],
            ['name' => 'A$10 voucher code', 'type' => 'voucher_code', 'value' => 1000, 'points_cost' => 200, 'validity_days' => 90, 'is_active' => true],
            ['name' => 'Jump to Sapling', 'type' => 'tier_upgrade', 'target_tier_id' => $sapling?->id, 'points_cost' => 300, 'is_active' => true],
        ]);

        $loyalty = app(Loyalty::class);
        foreach (['Nadia Hassan' => 'A$10 voucher code', 'Chiamaka Obi' => 'Free puff-puff'] as $name => $reward) {
            $customer = Customer::query()->where('name', $name)->first();
            $r = LoyaltyReward::query()->where('name', $reward)->first();
            if ($customer !== null && $r !== null) {
                $loyalty->redeemToGift($customer, $r);
            }
        }
    }
}
