{{-- Sidebar promo: the restaurant's own dish photo (or an illustration) and an upgrade button. Hidden on the top plan. --}}
@php
    $tenant = filament()->getTenant();
    $sub = $tenant instanceof \App\Models\Tenant ? app(\App\Billing\SubscriptionService::class)->current($tenant) : null;
    $topPlanId = \App\Models\Plan::query()->where('is_active', true)->where('type', '!=', 'complimentary')->orderByDesc('sort')->value('id');
    // Nothing to unlock: the top plan, or any plan (e.g. "Demo (all modules)") that already grants every module.
    $plan = $tenant instanceof \App\Models\Tenant ? app(\App\Support\Tenancy\TenantPlan::class)->current($tenant) : null;
    $everything = $plan !== null && collect(app(\App\Support\Modules\ModuleRegistry::class)->all())->every(fn ($m) => $m->feature === null || \App\Support\Tenancy\TenantPlan::grants($plan, $m->feature));
    $onTop = $everything || ($sub !== null && $sub->plan_id === $topPlanId);
    $photo = $onTop ? null : rescue(fn () => \App\Models\MenuItem::query()->whereHas('media', fn ($q) => $q->where('collection_name', 'photo'))->latest('id')->first()?->getFirstMediaUrl('photo'), null, false);
    $billing = rescue(fn () => \App\Filament\Restaurant\Pages\Billing::getUrl(), null, false);
    $canBilling = auth()->user()?->can('billing.manage') ?? false;
@endphp
@if (! $onTop && $billing && $canBilling)
    <div class="m-3 overflow-hidden rounded-[14px] bg-[var(--coral-50)] p-3 text-center dark:bg-[var(--card-tint)]" x-show="$store.sidebar.isOpen">
        @if ($photo)
            <img src="{{ $photo }}" alt="" class="mx-auto mb-2 h-20 w-full rounded-[10px] object-cover">
        @else
            <svg viewBox="0 0 120 60" class="mx-auto mb-2 h-16" aria-hidden="true"><ellipse cx="60" cy="44" rx="44" ry="10" fill="#fac7b6"/><path d="M24 40a36 26 0 0 1 72 0Z" fill="#e8603c"/><circle cx="60" cy="12" r="4" fill="#f6a58c"/></svg>
        @endif
        <p class="text-[13px] font-semibold text-[var(--text-strong)]">{{ __('Unlock more tools — upgrade your plan') }}</p>
        <a href="{{ $billing }}" class="c-btn c-btn-primary mt-2 w-full !min-h-9 text-[13px]">{{ __('Upgrade plan') }}</a>
    </div>
@endif
