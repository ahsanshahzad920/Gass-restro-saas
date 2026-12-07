<?php

declare(strict_types=1);

use App\Filament\Restaurant\Pages\Billing;
use App\Models\Subscription;
use Livewire\Livewire;

// Regression: an active plan showed both "Resume plan" and "Cancel plan".
it('shows only Cancel for an active plan and only Resume once it is set to cancel', function (): void {
    $tenant = withAllModules(restaurant());
    inPanel($tenant);

    Livewire::test(Billing::class)->assertSee(__('Cancel plan'))->assertDontSee(__('Resume plan'))->assertDontSee(__('Update payment details'));

    Subscription::query()->update(['cancel_at_period_end' => true]);
    Livewire::test(Billing::class)->assertSee(__('Resume plan'))->assertDontSee(__('Cancel plan'));
});
