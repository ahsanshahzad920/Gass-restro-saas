<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\PaymentGateway;
use App\Enums\UsageMetric;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\PlanPrice;
use App\Models\PlatformGateway;
use Illuminate\Database\Seeder;

/**
 * The three public plans with USD and AUD prices (yearly = 10 × monthly), the feature catalogue the
 * pricing table shows, and a row per subscription gateway. Safe to run again: prices already
 * edited on Platform > Plans are kept.
 */
class BillingSeeder extends Seeder
{
    /** Plan key => [name, tagline, popular, trial days, USD monthly, AUD monthly, modules, limits]. */
    private const array PLANS = [
        'starter' => ['Starter', 'Your menu online and orders coming in.', false, 14, 8000, 4500,
            ['catalog', 'orders', 'website', 'reservations'],
            ['menu_items' => 150, 'orders_per_month' => 1000, 'staff_seats' => 3, 'branches' => 1, 'storage_mb' => 1024]],
        'growth' => ['Growth', 'Run the whole restaurant from one place.', true, 14, 20000, 8900,
            ['catalog', 'orders', 'website', 'reservations', 'pos', 'floors', 'delivery', 'growth', 'reports'],
            ['menu_items' => 500, 'orders_per_month' => 5000, 'staff_seats' => 15, 'branches' => 3, 'storage_mb' => 5120]],
        'pro' => ['Pro', 'Several branches, stock control and no caps on orders.', false, 14, 35000, 17900,
            ['catalog', 'orders', 'website', 'reservations', 'pos', 'floors', 'delivery', 'growth', 'reports', 'inventory'],
            ['menu_items' => null, 'orders_per_month' => null, 'staff_seats' => null, 'branches' => 10, 'storage_mb' => 20480]],
    ];

    private const array MODULE_NAMES = [
        'catalog' => ['Menu, modifiers and photos', 'menu'],
        'orders' => ['Online ordering, pickup and delivery', 'orders'],
        'website' => ['Restaurant website with themes', 'website'],
        'reservations' => ['Table reservations', 'orders'],
        'pos' => ['Point of sale and kitchen display', 'operations'],
        'floors' => ['Floor plans and QR table ordering', 'operations'],
        'delivery' => ['Delivery zones and delivery-app orders', 'orders'],
        'growth' => ['Loyalty, gift cards and promotions', 'marketing'],
        'reports' => ['Reports and dashboards', 'insights'],
        'inventory' => ['Stock, recipes and suppliers', 'operations'],
    ];

    public function run(): void
    {
        $sort = 0;
        foreach (self::MODULE_NAMES as $module => [$name, $group]) {
            PlanFeature::query()->updateOrCreate(['key' => "module.{$module}"], ['type' => 'flag', 'name' => ['en' => $name], 'group' => $group, 'sort' => $sort += 10]);
        }
        foreach (UsageMetric::cases() as $metric) {
            PlanFeature::query()->updateOrCreate(['key' => $metric->value], ['type' => 'limit', 'name' => ['en' => ucfirst($metric->label())], 'group' => 'limits', 'sort' => $sort += 10]);
        }

        $order = 0;
        foreach (self::PLANS as $key => [$name, $tagline, $popular, $trial, $usd, $aud, $modules, $limits]) {
            $plan = Plan::withTrashed()->where('key', $key)->first() ?? new Plan(['key' => $key]);
            $plan->fill([
                'name' => $plan->exists ? $plan->getTranslations('name') : ['en' => $name],
                'tagline' => $plan->exists ? $plan->getTranslations('tagline') : ['en' => $tagline],
                'features' => $plan->exists && $plan->features !== [] ? $plan->features : array_fill_keys(array_map(fn (string $m): string => "module.{$m}", $modules), true),
                'limits' => $plan->exists && $plan->limits !== [] ? $plan->limits : $limits,
                'is_popular' => $plan->exists ? $plan->is_popular : $popular,
                'trial_days' => $plan->exists ? $plan->trial_days : $trial,
                'is_active' => $plan->exists ? $plan->is_active : true,
                'sort' => $order += 10,
            ])->save();

            foreach (['USD' => $usd, 'AUD' => $aud] as $currency => $monthly) {
                foreach (['monthly' => $monthly, 'yearly' => $monthly * 10] as $interval => $amount) {
                    PlanPrice::query()->firstOrCreate(['plan_id' => $plan->id, 'interval' => $interval, 'currency_code' => $currency], ['amount_minor' => $amount, 'is_active' => true]);
                }
            }
        }

        foreach ([PaymentGateway::Stripe, PaymentGateway::PayPal] as $i => $gateway) {
            PlatformGateway::query()->firstOrCreate(['gateway' => $gateway], ['is_enabled' => true, 'is_test_mode' => true, 'sort' => $i]);
        }
    }
}
