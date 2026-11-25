@use('App\Enums\TenantStatus')
<x-layouts.app :title="$restaurant->name" wide :nav="[['label' => __('Restaurants'), 'url' => route('admin.restaurants'), 'active' => true]]">
    <div class="flex flex-wrap items-center justify-between gap-3"><h1 class="text-3xl font-extrabold">{{ $restaurant->name }}</h1><x-status :status="$restaurant->status" /></div>
    <p class="mt-2 text-ink-soft">{{ $restaurant->owner?->name }}, <span class="break-all">{{ $restaurant->owner?->email }}</span>, <span dir="ltr">{{ $restaurant->subdomain() }}</span></p>
    @if ($restaurant->rejection_reason || $restaurant->suspension_reason)<p class="mt-2 font-medium text-beet-800">{{ $restaurant->suspension_reason ?? $restaurant->rejection_reason }}</p>@endif

    <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <section class="card">
            <h2 class="text-xl font-bold">{{ __('Decision') }}</h2>
            @if ($restaurant->status->canBecome(TenantStatus::Active) && $restaurant->status !== TenantStatus::Pending)
                <form method="POST" action="{{ route('admin.restaurants.status', $restaurant->ulid) }}" class="mt-4">@csrf @method('PUT')<input type="hidden" name="status" value="active">
                    <button type="submit" class="button button-primary">{{ $restaurant->status === TenantStatus::Suspended ? __('Reactivate') : __('Approve and go live') }}</button></form>
            @endif
            @foreach ([[TenantStatus::Rejected, __('Reject')], [TenantStatus::Suspended, __('Suspend')]] as [$target, $label])
                @if ($restaurant->status->canBecome($target))
                    <form method="POST" action="{{ route('admin.restaurants.status', $restaurant->ulid) }}" class="mt-5 space-y-3">@csrf @method('PUT')<input type="hidden" name="status" value="{{ $target->value }}">
                        <x-field :label="__('Reason, sent to the owner')" name="reason" :id="'reason-'.$target->value" maxlength="255" required />
                        <button type="submit" class="button button-danger">{{ $label }}</button></form>
                @endif
            @endforeach
            @if ($restaurant->status === TenantStatus::Pending)<p class="mt-3 text-ink-soft">{{ __('The owner has not finished setting up yet.') }}</p>@endif
        </section>

        <section class="card">
            <h2 class="text-xl font-bold">{{ __('View as restaurant') }}</h2>
            <p class="mt-2 text-ink-soft">{{ __('Opens the owner dashboard for up to :minutes minutes. The reason and everything you do are recorded.', ['minutes' => config('dinein.impersonation_minutes')]) }}</p>
            <form method="POST" action="{{ route('admin.restaurants.impersonate', $restaurant->ulid) }}" class="mt-4 space-y-3">@csrf
                <x-field :label="__('Reason')" name="reason" id="reason-impersonate" minlength="5" maxlength="255" required />
                <button type="submit" class="button button-quiet">{{ __('Open dashboard') }}</button></form>
        </section>
    </div>

    <section class="card mt-6">
        <h2 class="text-xl font-bold">{{ __('Recent activity') }}</h2>
        <ul class="mt-4 divide-y divide-line">
            @forelse ($activities as $activity)
                <li class="flex flex-wrap justify-between gap-2 py-3"><span>{{ $activity->description }}@if ($activity->impersonator_id) <span class="rounded-full bg-marigold-100 px-2 py-0.5 text-sm text-marigold-900">{{ __('by admin') }}</span>@endif<br><span class="text-sm text-ink-soft">{{ $activity->causer?->name }}</span></span><time class="text-sm text-ink-soft" datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->diffForHumans() }}</time></li>
            @empty
                <li class="py-3 text-ink-soft">{{ __('Nothing recorded yet.') }}</li>
            @endforelse
        </ul>
    </section>
</x-layouts.app>
