<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\GiftCardBatch;
use App\Models\LoyaltyProgram;
use App\Models\MenuCategory;
use App\Models\User;
use App\Support\Growth\GiftCards;
use App\Support\Growth\Loyalty;

/** Customers with points, a loyalty program with tiers and rewards, offers of each kind, and gift cards. */
final class GrowthDemo
{
    public static function run(): void
    {
        if (LoyaltyProgram::query()->exists()) {
            return;
        }

        $program = LoyaltyProgram::query()->create(['name' => 'Baobab Circle', 'points_per_unit' => 1, 'expiry_days' => 365, 'is_active' => true]);
        $program->tiers()->createMany([['name' => 'Seed', 'min_points' => 0, 'multiplier' => 1], ['name' => 'Sapling', 'min_points' => 500, 'multiplier' => 1.25], ['name' => 'Baobab', 'min_points' => 2000, 'multiplier' => 1.5]]);
        $program->rewards()->createMany([
            ['name' => 'A$5 off', 'type' => 'amount', 'value' => 500, 'points_cost' => 100, 'is_active' => true],
            ['name' => '10% off the bill', 'type' => 'percent', 'value' => 10, 'points_cost' => 250, 'is_active' => true],
        ]);

        $loyalty = app(Loyalty::class);
        foreach ([['Chiamaka Obi', '0411000111', 'chiamaka@example.com', 620], ['Tom Nguyen', '0411000222', 'tom@example.com', 140], ['Nadia Hassan', '0411000333', null, 2300], ['Kwesi Boateng', '0411000444', 'kwesi@example.com', 40]] as [$name, $phone, $email, $points]) {
            $customer = new Customer;
            $customer->forceFill(['name' => $name, 'phone' => $phone, 'email' => $email, 'accepts_marketing' => true, 'notes' => $name === 'Nadia Hassan' ? 'Peanut allergy. Likes the window table.' : null])->save();
            $loyalty->adjust($customer, $points, 'Welcome points', User::query()->where('email', 'owner@example.com')->firstOrFail());
        }

        Coupon::query()->create(['kind' => 'voucher', 'code' => 'WELCOME10', 'name' => 'Welcome 10% off', 'type' => CouponType::Percentage, 'percent' => 10, 'max_discount_minor' => 2000, 'max_uses' => 500, 'is_active' => true]);
        Coupon::query()->create(['kind' => 'promotion', 'code' => 'PROMO-HAPPYHOUR', 'name' => 'Afternoon drinks 20% off', 'type' => CouponType::Percentage, 'percent' => 20, 'is_active' => true,
            'rules' => ['weekdays' => [1, 2, 3, 4, 5], 'from' => '15:00', 'until' => '17:30', 'category_ids' => [MenuCategory::query()->get()->first(fn ($c) => $c->getTranslation('name', 'en') === 'Drinks')?->id]]]);
        Coupon::query()->create(['kind' => 'manual', 'code' => 'MANUAL-STAFF', 'name' => 'Staff meal 50%', 'type' => CouponType::Percentage, 'percent' => 50, 'is_active' => true]);
        Coupon::query()->create(['kind' => 'manual', 'code' => 'MANUAL-SORRY', 'name' => 'Sorry, A$10 off', 'type' => CouponType::FixedAmount, 'amount_minor' => 1000, 'is_active' => true]);

        $cards = app(GiftCards::class);
        $cards->issue(5000, now()->addYear()->toDateString());
        $cards->issue(10000, now()->addYear()->toDateString());
        $batch = GiftCardBatch::query()->create(['name' => 'Office party, December', 'prefix' => 'XMAS', 'quantity' => 5, 'value_minor' => 2500, 'expires_on' => now()->addMonths(6)->toDateString()]);
        $cards->batch($batch);
    }
}
