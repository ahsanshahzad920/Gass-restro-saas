<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BillingInterval;
use App\Enums\PaymentGateway;
use App\Enums\SubscriptionStatus;
use App\Models\PlanPrice;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'plan_price_id' => PlanPrice::factory(),
            'plan_id' => fn (array $attributes) => PlanPrice::query()->findOrFail($attributes['plan_price_id'])->plan_id,
            'status' => SubscriptionStatus::Active,
            'interval' => BillingInterval::Monthly,
            'currency_code' => 'USD',
            'amount_minor' => 1900,
            'gateway' => PaymentGateway::Stripe,
        ];
    }
}
