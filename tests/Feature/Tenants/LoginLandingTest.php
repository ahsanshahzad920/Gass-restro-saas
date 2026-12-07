<?php

declare(strict_types=1);

use App\Models\Plan;
use App\Support\Modules\TenantModules;
use App\Support\Tenancy\TenantPlan;

// Each person lands where they work: super-admin on /admin, owner on the Hub, cashier on the POS, kitchen on the KDS.
it('sends each role to its own home after login', function (): void {
    $tenant = withAllModules(restaurant());
    Plan::query()->update(['limits' => []]);
    $kitchen = staffOf($tenant, 'kitchen');
    $cashier = staffOf($tenant, 'cashier');

    $this->actingAs($tenant->owner)->get(central('dashboard'))->assertRedirect(route('panel.home', $tenant->slug));
    $this->actingAs($tenant->owner)->get(central("manage/{$tenant->slug}/welcome"))->assertRedirect(central("manage/{$tenant->slug}"));
    $this->actingAs($tenant->owner)->get(central("manage/{$tenant->slug}"))->assertRedirectContains("manage/{$tenant->slug}/getting-started"); // onboarding first, then the Hub
    $this->actingAs($cashier)->get(central("manage/{$tenant->slug}/welcome"))->assertRedirect(central("manage/{$tenant->slug}/pos"));
    $this->actingAs($kitchen)->get(central("manage/{$tenant->slug}/welcome"))->assertRedirect(central("manage/{$tenant->slug}/kds"));
});

it('opens the back office (not the plan picker) for a restaurant on the fallback plan', function (): void {
    config(['dinein.fallback_plan' => 'starter']);
    Plan::query()->where('key', 'starter')->update(['features' => ['module.website' => true]]);
    app(TenantPlan::class)->forget();
    app(TenantModules::class)->forget();
    $tenant = restaurant();

    $this->actingAs($tenant->owner)->get(central("manage/{$tenant->slug}/welcome"))->assertRedirect(central("manage/{$tenant->slug}"));
});
