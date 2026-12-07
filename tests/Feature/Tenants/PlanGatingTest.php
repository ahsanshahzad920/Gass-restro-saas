<?php

declare(strict_types=1);

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Support\Modules\TenantModules;
use App\Support\Tenancy\TenantPlan;

// Regression: owners got 403 on their own restaurant (stale "no plan" cache, demo plan without newer modules,
// hub gated on the reports module, restaurants that never subscribed had every module off).

it('picks up a new subscription in the same request (no stale "no plan" cache)', function (): void {
    $tenant = restaurant();
    expect(app(TenantModules::class)->enabled($tenant, 'website'))->toBeFalse();

    $price = PlanPrice::factory()->for(Plan::factory()->state(['features' => ['module.website' => true]]))->create();
    $tenant->run(fn () => Subscription::factory()->create(['plan_price_id' => $price->id, 'status' => SubscriptionStatus::Active]));

    expect(app(TenantModules::class)->enabled($tenant, 'website'))->toBeTrue();
});

it('drops the cache when a plan gains a feature', function (): void {
    $plan = Plan::factory()->create(['features' => []]);
    $price = PlanPrice::factory()->for($plan)->create();
    $tenant = restaurant();
    $tenant->run(fn () => Subscription::factory()->create(['plan_price_id' => $price->id, 'status' => SubscriptionStatus::Active]));
    expect(app(TenantModules::class)->enabled($tenant, 'website'))->toBeFalse();

    $plan->update(['features' => ['module.website' => true]]);

    expect(app(TenantModules::class)->enabled($tenant, 'website'))->toBeTrue();
});

it('grants every module, including later ones, to a plan with the "*" feature', function (): void {
    $tenant = restaurant();
    $price = PlanPrice::factory()->for(Plan::factory()->state(['key' => 'demo-all', 'features' => ['*' => true]]))->create();
    $tenant->run(fn () => Subscription::factory()->create(['plan_price_id' => $price->id, 'status' => SubscriptionStatus::Active]));

    expect(app(TenantModules::class)->enabled($tenant, 'website'))->toBeTrue()
        ->and(app(TenantModules::class)->enabled($tenant, 'assistant'))->toBeTrue();
    $this->actingAs($tenant->owner)->get(central("manage/{$tenant->slug}/website/appearance"))->assertOk();
});

it('gives a restaurant that never subscribed the fallback plan, but not one whose subscription ended', function (): void {
    config(['dinein.fallback_plan' => 'starter']);
    Plan::query()->where('key', 'starter')->update(['features' => ['module.website' => true]]);
    $tenant = restaurant();
    expect(app(TenantPlan::class)->current($tenant)?->key)->toBe('starter')
        ->and(app(TenantModules::class)->enabled($tenant, 'website'))->toBeTrue();

    $price = PlanPrice::factory()->for(Plan::factory()->state(['features' => []]))->create();
    $tenant->run(fn () => Subscription::factory()->create(['plan_price_id' => $price->id, 'status' => SubscriptionStatus::Canceled]));
    expect(app(TenantPlan::class)->current($tenant))->toBeNull();
});

it('opens the hub for owners and managers without the reports module', function (): void {
    $tenant = restaurant();

    $this->actingAs($tenant->owner)->get(central("manage/{$tenant->slug}/hub"))->assertOk();
});
